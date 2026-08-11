<?php

declare(strict_types=1);

final class SvgDocumentService
{
    public function render(array $template, array $row = [], array $mappings = [], ?int $serialNumber = null): string
    {
        $pages = $this->templatePages($template);
        if (!$pages) {
            $pages[] = [
                'background_path' => $template['background_path'] ?? '',
                'canvas_width' => (int) ($template['canvas_width'] ?? 1200),
                'canvas_height' => (int) ($template['canvas_height'] ?? 675),
                'layers' => $template['layers'] ?? [],
            ];
        }

        $pageSvgs = [];
        $globalHeight = 0;
        $pageOffsets = [];
        $gap = 24;

        foreach ($pages as $index => $page) {
            $pageOffsets[$index] = $globalHeight;
            $pageSvgs[$index] = $this->renderPageMarkup($page, $row, $mappings, 0, $globalHeight, $serialNumber);
            $globalHeight += (int) ($page['canvas_height'] ?? 675) + ($index < count($pages) - 1 ? $gap : 0);
        }

        $maxWidth = 0;
        foreach ($pages as $page) {
            $maxWidth = max($maxWidth, (int) ($page['canvas_width'] ?? 1200));
        }
        $maxWidth = max(320, $maxWidth);
        $globalHeight = max(200, $globalHeight);

        $parts = [
            sprintf(
                '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">',
                $maxWidth,
                $globalHeight,
                $maxWidth,
                $globalHeight
            ),
            sprintf(
                '<rect width="%d" height="%d" fill="#e5e7eb"/>',
                $maxWidth,
                $globalHeight
            ),
        ];

        foreach ($pages as $index => $page) {
            $parts[] = $pageSvgs[$index];
        }

        $parts[] = '</svg>';

        return implode('', array_filter($parts));
    }

    public function renderSingle(array $template, int $pageIndex = 0, array $row = [], array $mappings = [], ?int $serialNumber = null): string
    {
        $pages = $this->templatePages($template);
        $page = $pages[$pageIndex] ?? null;
        if (!$page) {
            $page = [
                'background_path' => $template['background_path'] ?? '',
                'canvas_width' => (int) ($template['canvas_width'] ?? 1200),
                'canvas_height' => (int) ($template['canvas_height'] ?? 675),
                'layers' => $template['layers'] ?? [],
            ];
        }

        return $this->renderStandalonePage($page, $row, $mappings, $serialNumber);
    }

    public function saveOutput(int $jobId, int $rowIndex, string $svg): array
    {
        $directory = app_storage_path('generated/' . $jobId);
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $filename = sprintf('document-%04d.svg', $rowIndex + 1);
        $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;
        file_put_contents($fullPath, $svg);

        return [
            'output_filename' => $filename,
            'output_path' => 'generated/' . $jobId . '/' . $filename,
            'absolute_path' => $fullPath,
        ];
    }

    public function templatePages(array $template): array
    {
        if (is_array($template['pages'] ?? null) && $template['pages']) {
            return array_values($template['pages']);
        }

        $fallbackLayers = $template['layers'] ?? [];
        if (!$fallbackLayers) {
            return [];
        }

        return [[
            'background_path' => $template['background_path'] ?? '',
            'canvas_width' => (int) ($template['canvas_width'] ?? 1200),
            'canvas_height' => (int) ($template['canvas_height'] ?? 675),
            'layers' => $fallbackLayers,
        ]];
    }

    private function renderStandalonePage(array $page, array $row, array $mappings, ?int $serialNumber = null): string
    {
        $width = max(320, (int) ($page['canvas_width'] ?? 1200));
        $height = max(200, (int) ($page['canvas_height'] ?? 675));
        $background = app_embed_file_data_uri($page['background_path'] ?? null);

        $parts = [
            sprintf(
                '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">',
                $width,
                $height,
                $width,
                $height
            ),
            '<rect width="100%" height="100%" fill="#0f1420"/>',
        ];

        if ($background) {
            $parts[] = sprintf(
                '<image href="%s" x="0" y="0" width="%d" height="%d" preserveAspectRatio="none"/>',
                app_xml($background),
                $width,
                $height
            );
        }

        foreach (($page['layers'] ?? []) as $index => $layer) {
            if (!(bool) ($layer['is_visible'] ?? true)) {
                continue;
            }
            $parts[] = $this->renderLayer($layer, $row, $mappings, $index, $serialNumber);
        }

        $parts[] = '</svg>';
        return implode('', array_filter($parts));
    }

    private function renderPageMarkup(array $page, array $row, array $mappings, int $offsetX, int $offsetY, ?int $serialNumber = null): string
    {
        $width = max(320, (int) ($page['canvas_width'] ?? 1200));
        $height = max(200, (int) ($page['canvas_height'] ?? 675));
        $background = app_embed_file_data_uri($page['background_path'] ?? null);

        $parts = [
            sprintf(
                '<g transform="translate(%d %d)">',
                $offsetX,
                $offsetY
            ),
            sprintf(
                '<rect x="0" y="0" width="%d" height="%d" fill="#ffffff" stroke="#cbd5e1" stroke-width="2"/>',
                $width,
                $height
            ),
        ];

        if ($background) {
            $parts[] = sprintf(
                '<image href="%s" x="0" y="0" width="%d" height="%d" preserveAspectRatio="none"/>',
                app_xml($background),
                $width,
                $height
            );
        }

        foreach (($page['layers'] ?? []) as $index => $layer) {
            if (!(bool) ($layer['is_visible'] ?? true)) {
                continue;
            }
            $parts[] = $this->renderLayer($layer, $row, $mappings, $index, $serialNumber);
        }

        $parts[] = '</g>';
        return implode('', array_filter($parts));
    }

    private function renderLayer(array $layer, array $row, array $mappings, int $index, ?int $serialNumber = null): string
    {
        $type = $layer['layer_type'] ?? 'text';
        $sourceMode = $layer['source_mode'] ?? 'static';
        $style = is_array($layer['style'] ?? null) ? $layer['style'] : [];
        $x = (float) ($layer['pos_x'] ?? 0);
        $y = (float) ($layer['pos_y'] ?? 0);
        $width = (float) ($layer['box_width'] ?? 0);
        $height = (float) ($layer['box_height'] ?? 0);
        $rotation = (float) ($layer['rotation_deg'] ?? 0);
        $opacity = (float) ($layer['opacity'] ?? 1);
        $transform = $rotation !== 0.0 ? sprintf(' rotate(%s %s %s)', $rotation, $x, $y) : '';

        if ($type === 'image') {
            $relativePath = (string) ($layer['image_path'] ?? '');

            if ($sourceMode === 'placeholder') {
                $placeholderKey = (string) ($layer['placeholder_key'] ?? '');
                $column = $mappings[$placeholderKey] ?? $placeholderKey;
                $candidate = $column ? trim((string) ($row[$column] ?? '')) : '';
                if ($candidate !== '' && str_contains($candidate, 'storage/')) {
                    $relativePath = ltrim(str_replace(app_base_path() . DIRECTORY_SEPARATOR, '', $candidate), DIRECTORY_SEPARATOR);
                } elseif ($candidate !== '' && !str_starts_with($candidate, 'http')) {
                    $relativePath = trim($candidate, '/');
                }
            }

            $dataUri = app_embed_file_data_uri($relativePath);
            if (!$dataUri) {
                return '';
            }

            return sprintf(
                '<image href="%s" x="%s" y="%s" width="%s" height="%s" opacity="%s" transform="%s" preserveAspectRatio="xMidYMid slice"/>',
                app_xml($dataUri),
                $x,
                $y,
                max($width, 1),
                max($height, 1),
                $opacity,
                app_xml(trim($transform))
            );
        }

        $content = (string) ($layer['text_content'] ?? '');
        $placeholderKey = (string) ($layer['placeholder_key'] ?? '');

        if ($sourceMode === 'placeholder') {
            $column = $mappings[$placeholderKey] ?? $placeholderKey;
            $value = $row ? (string) ($row[$column] ?? '') : '';
            if ($value !== '') {
                $content = $value;
            } elseif ($placeholderKey !== '') {
                $content = sprintf('{{ %s }}', $placeholderKey);
            }
        } elseif ($sourceMode === 'sent_date') {
            $content = app_document_date();
        } elseif ($sourceMode === 'serial_number') {
            if ($serialNumber !== null) {
                $content = (string) $serialNumber;
            } else {
                $label = trim((string) ($layer['label'] ?? ''));
                $content = $label !== '' ? $label : 'SERIAL';
            }
        }

        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [''];
        $fontSize = (int) ($style['fontSize'] ?? 32);
        $fontFamily = (string) ($style['fontFamily'] ?? 'Helvetica, Arial, sans-serif');
        $fontWeight = (string) ($style['fontWeight'] ?? '700');
        $fill = (string) ($style['color'] ?? '#ffffff');
        $textAlign = (string) ($style['textAlign'] ?? 'left');
        $letterSpacing = (float) ($style['letterSpacing'] ?? 0);
        $lineHeight = (float) ($style['lineHeight'] ?? 1.2);

        $anchor = 'start';
        $textX = $x;

        if ($textAlign === 'center') {
            $anchor = 'middle';
            $textX = $x + ($width > 0 ? $width / 2 : 0);
        } elseif ($textAlign === 'right') {
            $anchor = 'end';
            $textX = $x + ($width > 0 ? $width : 0);
        }

        $text = sprintf(
            '<text x="%s" y="%s" fill="%s" font-size="%d" font-family="%s" font-weight="%s" letter-spacing="%s" text-anchor="%s" opacity="%s" transform="%s">',
            $textX,
            $y + $fontSize,
            app_xml($fill),
            $fontSize,
            app_xml($fontFamily),
            app_xml($fontWeight),
            $letterSpacing,
            $anchor,
            $opacity,
            app_xml(trim($transform))
        );

        foreach ($lines as $lineNumber => $line) {
            $dy = $lineNumber === 0 ? 0 : $fontSize * $lineHeight;
            $text .= sprintf(
                '<tspan x="%s" dy="%s">%s</tspan>',
                $textX,
                $dy,
                app_xml($line)
            );
        }

        $text .= '</text>';
        return $text;
    }
}
