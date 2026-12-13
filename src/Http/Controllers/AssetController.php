<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Controllers;

use BadRush\Grapher\Models\GrapherAsset;
use BadRush\Grapher\Models\GrapherPanel;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use BadRush\Grapher\Services\AssetStorageService;
use BadRush\Grapher\Support\LibreNmsBridge;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use RuntimeException;

final class AssetController extends Controller
{
    public function __construct(
        private readonly GrapherDashboardPolicy $policy,
        private readonly AssetStorageService $storage,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->viewAny($user), 403);

        $q = trim($request->string('q')->toString());
        $query = GrapherAsset::query()
            ->where('kind', GrapherAsset::KIND_VENDOR)
            ->orderByDesc('id');

        if ($q !== '') {
            $query->where('original_name', 'like', '%'.$q.'%');
        }

        /** @var Collection<int, GrapherAsset> $rows */
        $rows = $query->limit(200)->get();

        return response()->json([
            'assets' => $rows->map(static fn (GrapherAsset $a): array => self::serializeAsset($a))->values()->all(),
            'vendorDir' => 'storage/app/grapher/assets/vendors',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->create($user), 403);

        $request->validate([
            'kind' => ['sometimes', 'in:vendor'],
            'file' => ['required', 'file', 'max:2048'],
        ]);

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return response()->json(['message' => 'Uploaded file missing.'], 422);
        }

        try {
            $asset = $this->storage->storeUpload(
                $file,
                (string) $request->input('kind', GrapherAsset::KIND_VENDOR),
                LibreNmsBridge::userId($user),
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'asset' => self::serializeAsset($asset),
        ], 201);
    }

    public function sync(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->create($user), 403);

        $summary = $this->storage->syncVendorFolder(LibreNmsBridge::userId($user));

        /** @var Collection<int, GrapherAsset> $rows */
        $rows = GrapherAsset::query()
            ->where('kind', GrapherAsset::KIND_VENDOR)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json([
            'summary' => $summary,
            'assets' => $rows->map(static fn (GrapherAsset $a): array => self::serializeAsset($a))->values()->all(),
        ]);
    }

    public function destroy(Request $request, GrapherAsset $asset): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($this->policy->create($user), 403);

        $inUse = GrapherPanel::query()->where('icon_asset_id', $asset->id)->exists();
        if ($inUse && ! $request->boolean('force')) {
            return response()->json(['message' => 'Vendor icon is currently assigned to one or more panels.'], 409);
        }

        $this->storage->deleteAsset($asset);

        return response()->json(['deleted' => true]);
    }

    public function showPublic(Request $request, GrapherAsset $asset): Response
    {
        $path = $this->storage->resolveLocalPath($asset);
        if ($path === null) {
            abort(404);
        }

        $bytes = file_get_contents($path);
        if (! is_string($bytes)) {
            abort(500);
        }

        $etag = '"'.$asset->sha256.'"';
        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ]);
        }

        return response($bytes, 200, [
            'Content-Type' => $asset->mime !== '' ? $asset->mime : 'image/png',
            'ETag' => $etag,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{id: int, kind: string, name: string, mime: string, width: int, height: int, url: string}
     */
    public static function serializeAsset(GrapherAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'kind' => $asset->kind,
            'name' => $asset->original_name,
            'mime' => $asset->mime,
            'width' => $asset->width,
            'height' => $asset->height,
            'url' => '/grapher/vendor-icons/'.$asset->id,
        ];
    }
}
