<?php

declare(strict_types=1);

namespace BadRush\Grapher\Document;

use BadRush\Grapher\Support\GraphPalette;

final class DocumentValidator
{
    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function validate(array $data): array
    {
        $errors = [];

        $title = $data['title'] ?? null;
        if (! is_string($title) || trim($title) === '') {
            $errors[] = 'Dashboard title is required.';
        }

        $tf = $data['defaultTimeframe'] ?? '3h';
        if (! is_string($tf) || ! in_array($tf, DashboardDocument::VALID_TIMEFRAMES, true)) {
            $errors[] = 'defaultTimeframe must be one of: '.implode(', ', DashboardDocument::VALID_TIMEFRAMES).'.';
        }

        $cols = $data['layoutCols'] ?? 3;
        if (! is_numeric($cols) || (int) $cols < 1 || (int) $cols > 4) {
            $errors[] = 'layoutCols must be between 1 and 4.';
        }

        $refresh = $data['refreshSeconds'] ?? 60;
        if (! is_numeric($refresh) || (int) $refresh < 15 || (int) $refresh > 3600) {
            $errors[] = 'refreshSeconds must be between 15 and 3600.';
        }

        if (isset($data['colorPalette'])) {
            $pal = $data['colorPalette'];
            if (! is_string($pal) || ! in_array($pal, GraphPalette::VALID_PALETTES, true)) {
                $errors[] = 'colorPalette must be one of: '.implode(', ', GraphPalette::VALID_PALETTES).'.';
            }
        }
        foreach (['customInColor', 'customOutColor'] as $hexField) {
            if (isset($data[$hexField]) && $data[$hexField] !== '') {
                $rawHex = $data[$hexField];
                if (! is_string($rawHex) || GraphPalette::sanitizeHex($rawHex) === null) {
                    $errors[] = "{$hexField} must be a valid 6-digit hex color (e.g. #4ea878).";
                }
            }
        }
        if (isset($data['graphStyle'])) {
            $gs = $data['graphStyle'];
            if (! is_string($gs) || ! in_array($gs, GraphPalette::VALID_STYLES, true)) {
                $errors[] = 'graphStyle must be one of: '.implode(', ', GraphPalette::VALID_STYLES).'.';
            }
        }
        if (isset($data['curveMode'])) {
            $cm = $data['curveMode'];
            if (! is_string($cm) || ! in_array($cm, GraphPalette::VALID_CURVES, true)) {
                $errors[] = 'curveMode must be one of: '.implode(', ', GraphPalette::VALID_CURVES).'.';
            }
        }
        if (isset($data['lineWidth'])) {
            $lw = $data['lineWidth'];
            if (! is_string($lw) || ! in_array($lw, GraphPalette::VALID_LINE_WIDTHS, true)) {
                $errors[] = 'lineWidth must be one of: '.implode(', ', GraphPalette::VALID_LINE_WIDTHS).'.';
            }
        }

        if (isset($data['scales'])) {
            if (! is_array($data['scales'])) {
                $errors[] = 'scales must be an array.';
            } else {
                foreach ($data['scales'] as $sIdx => $scale) {
                    if (! is_array($scale)) {
                        $errors[] = "scales[{$sIdx}] must be an object.";

                        continue;
                    }
                    if (! is_string($scale['name'] ?? null) || trim($scale['name']) === '') {
                        $errors[] = "scales[{$sIdx}].name is required.";
                    }
                    if (! is_array($scale['stops'] ?? null) || $scale['stops'] === []) {
                        $errors[] = "scales[{$sIdx}].stops must contain at least one stop.";
                    }
                }
            }
        }

        if (isset($data['panels'])) {
            if (! is_array($data['panels'])) {
                $errors[] = 'panels must be an array.';
            } else {
                foreach ($data['panels'] as $pIdx => $panel) {
                    if (! is_array($panel)) {
                        $errors[] = "panels[{$pIdx}] must be an object.";

                        continue;
                    }
                    if (! is_string($panel['title'] ?? null) || trim($panel['title']) === '') {
                        $errors[] = "panels[{$pIdx}].title is required.";
                    }
                    $type = $panel['type'] ?? PanelDef::TYPE_SINGLE;
                    if (! is_string($type) || ! in_array($type, [PanelDef::TYPE_SINGLE, PanelDef::TYPE_AGGREGATE, PanelDef::TYPE_OVERLAY], true)) {
                        $errors[] = "panels[{$pIdx}].type is invalid.";
                    }
                    $portIds = $panel['portIds'] ?? [];
                    if (! is_array($portIds) || $portIds === []) {
                        $errors[] = "panels[{$pIdx}].portIds must contain at least one port ID.";
                    } else {
                        foreach ($portIds as $pid) {
                            if (! is_numeric($pid) || (int) $pid <= 0) {
                                $errors[] = "panels[{$pIdx}].portIds must contain positive integer IDs.";
                                break;
                            }
                        }
                    }
                    $cap = $panel['capacity'] ?? null;
                    if (is_array($cap) && ($cap['source'] ?? CapacityDef::SOURCE_IFSPEED) === CapacityDef::SOURCE_MANUAL) {
                        $rawBps = $cap['bps'] ?? $cap['inBps'] ?? null;
                        if (! is_numeric($rawBps) || (float) $rawBps <= 0) {
                            $errors[] = "panels[{$pIdx}].capacity.bps must be greater than 0 when source is manual.";
                        }
                    }
                }
            }
        }

        return $errors;
    }
}
