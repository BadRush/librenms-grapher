<?php

declare(strict_types=1);

namespace BadRush\Grapher\Tests\Feature;

use BadRush\Grapher\Support\AssetManifest;
use BadRush\Grapher\Tests\TestCase;

final class BundleAssetTest extends TestCase
{
    public function test_asset_manifest_resolves_built_tv_and_builder_bundles_and_bundle_controller_serves_them(): void
    {
        $tvAssets = AssetManifest::entry('tv');
        $builderAssets = AssetManifest::entry('builder');

        self::assertNotEmpty($tvAssets['js']);
        self::assertNotEmpty($tvAssets['css']);
        self::assertNotEmpty($builderAssets['js']);

        $tvJs = $tvAssets['js'][0];
        $res = $this->get($tvJs);
        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');

        $etag = $res->headers->get('ETag');
        self::assertNotNull($etag);

        $this->withHeaders(['If-None-Match' => $etag])
            ->get($tvJs)
            ->assertStatus(304);

        $this->get('/grapher/assets/../composer.json')->assertNotFound();
    }
}
