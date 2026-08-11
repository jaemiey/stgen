<?php

declare(strict_types=1);

final class PdfDocumentService
{
    public function renderTemplate(array $template, array $row = [], array $mappings = [], string $pageTitle = 'Document', ?int $serialNumber = null): string
    {
        $svgService = $GLOBALS['app_svg'] ?? null;
        if ($svgService instanceof SvgDocumentService) {
            $pages = $svgService->templatePages($template);
        } else {
            $pages = $this->fallbackTemplatePages($template);
        }
        if (!$pages) {
            $pages[] = [
                'background_path' => $template['background_path'] ?? '',
                'canvas_width' => (int) ($template['canvas_width'] ?? 1200),
                'canvas_height' => (int) ($template['canvas_height'] ?? 675),
                'layers' => $template['layers'] ?? [],
            ];
        }

        $pageObjects = [];
        $pageRefs = [];
        $contentRefs = [];
        $imageObjects = [];
        $imageRefMap = [];
        $nextImageNum = 1;

        $fontObjects = [
            'F1' => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            'F2' => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];

        foreach ($pages as $pageIdx => $page) {
            $pageSvg = $this->renderPageToStandaloneSvg($page, $row, $mappings, $serialNumber);
            $parsed = $this->parseSvg($pageSvg);
            if (!$parsed) {
                throw new RuntimeException('Unable to parse generated SVG for PDF export.');
            }

            foreach ($parsed['images'] as $img) {
                $hash = md5(($img['mime'] ?? '') . '|' . ($img['binary'] ?? ''));
                if (!isset($imageRefMap[$hash])) {
                    $imageNum = $nextImageNum++;
                    $imageRefMap[$hash] = 'I' . $imageNum;
                    $imageObjects['I' . $imageNum] = $this->buildImageObject([$img]);
                }
            }

            $hashedImages = [];
            foreach ($parsed['images'] as $img) {
                $hash = md5(($img['mime'] ?? '') . '|' . ($img['binary'] ?? ''));
                $hashedImages[] = ['ref' => $imageRefMap[$hash] ?? 'I1'];
            }

            $pageImages = [];
            foreach ($parsed['elements'] as $el) {
                if ($el['type'] === 'image') {
                    $hash = md5(($el['mime'] ?? '') . '|' . ($el['binary'] ?? ''));
                    $pageImages[] = ['ref' => $imageRefMap[$hash] ?? 'I1'];
                }
            }

            $content = $this->buildPageContentWithImages($parsed['elements'], $parsed['width'], $parsed['height'], $pageImages);
            $contentRefs[] = $content;
            $pageObjects[] = [
                'width' => $parsed['width'],
                'height' => $parsed['height'],
            ];
        }

        $objects = [];
        $nextId = 1;
        $catalogId = $nextId++;
        $pagesId = $nextId++;

        $pageObjIds = [];
        foreach ($pageObjects as $_idx => $_p) {
            $pageObjIds[] = $nextId++;
        }
        $contentObjIds = [];
        foreach ($contentRefs as $_c) {
            $contentObjIds[] = $nextId++;
        }
        $fontObjIds = [];
        foreach (array_keys($fontObjects) as $_fkey) {
            $fontObjIds[$_fkey] = $nextId++;
        }
        $imageObjIds = [];
        foreach (array_keys($imageObjects) as $_ikey) {
            $imageObjIds[$_ikey] = $nextId++;
        }

        $objects[$catalogId] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';

        $kids = implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageObjIds));
        $objects[$pagesId] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageObjIds) . ' >>';

        foreach ($pageObjects as $idx => $page) {
            $pageId = $pageObjIds[$idx];
            $contentId = $contentObjIds[$idx];

            $xobjectEntries = [];
            foreach ($imageObjIds as $ikey => $iid) {
                $xobjectEntries[] = '/' . $ikey . ' ' . $iid . ' 0 R';
            }
            $xobjectsStr = $xobjectEntries ? ' /XObject << ' . implode(' ', $xobjectEntries) . ' >>' : '';

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >>%s >> /Contents %d 0 R >>',
                $pagesId,
                $this->formatNumber($page['width']),
                $this->formatNumber($page['height']),
                $fontObjIds['F1'],
                $fontObjIds['F2'],
                $xobjectsStr,
                $contentId
            );
        }

        foreach ($contentRefs as $idx => $content) {
            $objects[$contentObjIds[$idx]] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
        }

        foreach ($fontObjects as $fkey => $fobj) {
            $objects[$fontObjIds[$fkey]] = $fobj;
        }

        foreach ($imageObjects as $ikey => $iobj) {
            $objects[$imageObjIds[$ikey]] = $iobj;
        }

        ksort($objects, SORT_NUMERIC);
        return $this->assemble(array_values($objects));
    }

    private function renderPageToStandaloneSvg(array $page, array $row, array $mappings, ?int $serialNumber = null): string
    {
        $svgService = $GLOBALS['app_svg'] ?? null;
        if ($svgService instanceof SvgDocumentService) {
            $tmp = ['pages' => [$page]];
            return $svgService->renderSingle($tmp, 0, $row, $mappings, $serialNumber);
        }
        return $this->fallbackRenderStandalone($page, $row, $mappings, $serialNumber);
    }

    private function fallbackTemplatePages(array $template): array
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

    private function fallbackRenderStandalone(array $page, array $row, array $mappings, ?int $serialNumber = null): string
    {
        $width = max(320, (int) ($page['canvas_width'] ?? 1200));
        $height = max(200, (int) ($page['canvas_height'] ?? 675));
        $bg = function_exists('app_embed_file_data_uri') ? app_embed_file_data_uri($page['background_path'] ?? null) : null;
        $parts = [
            sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">', $width, $height, $width, $height),
            '<rect width="100%" height="100%" fill="#0f1420"/>',
        ];
        if ($bg) {
            $parts[] = sprintf('<image href="%s" x="0" y="0" width="%d" height="%d" preserveAspectRatio="none"/>', htmlspecialchars($bg), $width, $height);
        }
        foreach (($page['layers'] ?? []) as $layer) {
            if (empty($layer['is_visible'])) continue;
            $type = $layer['layer_type'] ?? 'text';
            if ($type === 'image') {
                $imgPath = (string) ($layer['image_path'] ?? '');
                if (($layer['source_mode'] ?? '') === 'placeholder') {
                    $pkey = (string) ($layer['placeholder_key'] ?? '');
                    $col = $mappings[$pkey] ?? $pkey;
                    $cand = $col ? trim((string) ($row[$col] ?? '')) : '';
                    if ($cand !== '' && str_contains($cand, 'storage/')) {
                        $imgPath = ltrim(str_replace((function_exists('app_base_path') ? app_base_path() : '') . DIRECTORY_SEPARATOR, '', $cand), DIRECTORY_SEPARATOR);
                    } elseif ($cand !== '' && !str_starts_with($cand, 'http')) {
                        $imgPath = trim($cand, '/');
                    }
                }
                $data = function_exists('app_embed_file_data_uri') ? app_embed_file_data_uri($imgPath) : null;
                if ($data) {
                    $parts[] = sprintf('<image href="%s" x="%s" y="%s" width="%s" height="%s" opacity="%s" preserveAspectRatio="xMidYMid slice"/>',
                        htmlspecialchars($data), $layer['pos_x'] ?? 0, $layer['pos_y'] ?? 0,
                        max((float)($layer['box_width'] ?? 0), 1), max((float)($layer['box_height'] ?? 0), 1),
                        (float)($layer['opacity'] ?? 1));
                }
            } else {
                $content = (string) ($layer['text_content'] ?? '');
                $pkey = (string) ($layer['placeholder_key'] ?? '');
                if (($layer['source_mode'] ?? '') === 'placeholder') {
                    $col = $mappings[$pkey] ?? $pkey;
                    $value = $row ? (string) ($row[$col] ?? '') : '';
                    if ($value !== '') $content = $value;
                    elseif ($pkey !== '') $content = sprintf('{{ %s }}', $pkey);
                } elseif (($layer['source_mode'] ?? '') === 'sent_date') {
                    $content = function_exists('app_document_date') ? app_document_date() : date('d-m-Y');
                } elseif (($layer['source_mode'] ?? '') === 'serial_number') {
                    if ($serialNumber !== null) {
                        $content = (string) $serialNumber;
                    } else {
                        $label = trim((string) ($layer['label'] ?? ''));
                        $content = $label !== '' ? $label : 'SERIAL';
                    }
                }
                $style = is_array($layer['style'] ?? null) ? $layer['style'] : [];
                $fs = (int) ($style['fontSize'] ?? 32);
                $ff = (string) ($style['fontFamily'] ?? 'Helvetica');
                $fw = (string) ($style['fontWeight'] ?? '700');
                $fill = (string) ($style['color'] ?? '#ffffff');
                $x = (float) ($layer['pos_x'] ?? 0);
                $y = (float) ($layer['pos_y'] ?? 0);
                $parts[] = sprintf('<text x="%s" y="%s" fill="%s" font-size="%d" font-family="%s" font-weight="%s">%s</text>',
                    $x, $y + $fs, htmlspecialchars($fill), $fs, htmlspecialchars($ff), htmlspecialchars($fw), htmlspecialchars($content));
            }
        }
        $parts[] = '</svg>';
        return implode('', $parts);
    }

    private function buildPageContentWithImages(array $elements, float $width, float $height, array $pageImageRefs): string
    {
        $pdf = "q\n";
        $pdf .= sprintf('1 0 0 -1 0 %s cm' . "\n", $this->formatNumber($height));
        $pdf .= "1 0 0 1 0 0 cm\n";

        $imageIdx = 0;
        $imageQueue = array_values($pageImageRefs);
        foreach ($elements as $element) {
            switch ($element['type']) {
                case 'rect':
                    $pdf .= $this->renderRect($element, $height);
                    break;
                case 'image':
                    $refObj = $imageQueue[$imageIdx] ?? ['ref' => 'I1'];
                    $resource = '/' . ($refObj['ref'] ?? 'I1') . ' Do';
                    $pdf .= $this->renderImageWithRef($element, $height, $resource);
                    $imageIdx++;
                    break;
                case 'text':
                    $pdf .= $this->renderText($element, $height);
                    break;
            }
        }

        $pdf .= "Q\n";
        return $pdf;
    }

    private function renderImageWithRef(array $image, float $height, string $resource): string
    {
        $x = $image['x'];
        $y = $image['y'];
        $w = $image['width'];
        $h = $image['height'];
        return sprintf(
            "q %s 0 0 -%s %s %s cm %s Q\n",
            $this->formatNumber($w),
            $this->formatNumber($h),
            $this->formatNumber($x),
            $this->formatNumber($y + $h),
            $resource
        );
    }

    public function render(string $svg, string $pageTitle = 'Document'): string
    {
        $parsed = $this->parseSvg($svg);
        if (!$parsed) {
            throw new RuntimeException('Unable to parse generated SVG for PDF export.');
        }

        $imageRefs = [];
        foreach ($parsed['images'] as $img) {
            $imageRefs[] = ['ref' => 'I1'];
        }

        $content = $this->buildPageContentWithImages($parsed['elements'], $parsed['width'], $parsed['height'], $imageRefs);

        $objects = [];
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $hasImage = !empty($parsed['images']);
        $objects[] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 5 0 R /F2 6 0 R >>%s >> /Contents 4 0 R >>',
            $this->formatNumber($parsed['width']),
            $this->formatNumber($parsed['height']),
            $hasImage ? ' /XObject << /I1 7 0 R >>' : ''
        );
        $objects[] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[] = $this->buildImageObject($parsed['images']);

        return $this->assemble($objects);
    }

    public function saveOutput(int $jobId, int $rowIndex, string $pdf, ?int $year = null, ?string $programCode = null, ?int $serialNumber = null, ?string $fullName = null, ?string $icNumber = null): array
    {
        $directory = app_storage_path('generated/' . $jobId);
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $year = $year ?? (int) date('Y');
        $buildFilename = static function () use ($year, $programCode, $serialNumber, $fullName, $icNumber, $rowIndex): string {
            $parts = [];
            $parts[] = (string) $year;
            $pCode = null;
            if ($programCode !== null && trim($programCode) !== '') {
                $trimmed = strtoupper(trim($programCode));
                if ($trimmed !== '') {
                    $pCode = preg_replace('/[^A-Z0-9]/', '', $trimmed);
                    if ($pCode !== '') {
                        $parts[] = $pCode;
                    }
                }
            }
            if ($serialNumber !== null && $serialNumber !== 0) {
                $parts[] = (string) $serialNumber;
            }
            if ($fullName !== null && trim($fullName) !== '') {
                $name = trim($fullName);
                $name = preg_replace('/[\\/:*?"<>|]+/', '', $name);
                $name = preg_replace('/\s+/', ' ', $name);
                $name = trim($name);
                if ($name !== '') {
                    $parts[] = strtoupper($name);
                }
            }
            if ($icNumber !== null && trim($icNumber) !== '') {
                $ic = trim($icNumber);
                $ic = preg_replace('/\s+/', '', $ic);
                $ic = preg_replace('/[\\/:*?"<>|]+/', '', $ic);
                $ic = preg_replace('/[^A-Za-z0-9\-]/', '', $ic);
                $ic = trim($ic, '-');
                if ($ic !== '') {
                    $parts[] = strtoupper($ic);
                }
            }
            if (count($parts) >= 2) {
                return implode('_', $parts) . '.pdf';
            }
            return sprintf('document-%04d.pdf', $rowIndex + 1);
        };

        $filename = $buildFilename();
        $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;
        if (is_file($fullPath)) {
            $base = pathinfo($filename, PATHINFO_FILENAME);
            $counter = 2;
            do {
                $filename = $base . '_' . $counter . '.pdf';
                $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;
                $counter++;
            } while (is_file($fullPath) && $counter < 1000);
        }

        file_put_contents($fullPath, $pdf);

        return [
            'output_filename' => $filename,
            'output_path' => 'generated/' . $jobId . '/' . $filename,
            'absolute_path' => $fullPath,
        ];
    }

    private function parseSvg(string $svg): ?array
    {
        if (!preg_match('#<svg\b[^>]*>#i', $svg, $openMatch)
            || !preg_match('#</svg>\s*$#i', $svg)) {
            return null;
        }

        $open = $openMatch[0];
        $rawWidth = $this->attrValue($open, 'width') ?: 1200;
        $rawHeight = $this->attrValue($open, 'height') ?: 675;
        $width = $this->resolveSvgLength((string) $rawWidth, 1200.0);
        $height = $this->resolveSvgLength((string) $rawHeight, 675.0);
        if ($width <= 0) {
            $width = 1200.0;
        }
        if ($height <= 0) {
            $height = 675.0;
        }

        $body = substr($svg, strlen($open), strrpos($svg, '</svg>') - strlen($open));
        $elements = $this->extractElements($body, $width, $height);

        return [
            'width' => $width,
            'height' => $height,
            'elements' => $elements,
            'images' => $this->collectImages($elements),
        ];
    }

    private function collectImages(array $elements): array
    {
        $images = [];
        foreach ($elements as $element) {
            if ($element['type'] === 'image') {
                $images[] = $element;
            }
        }
        return $images;
    }

    private function extractElements(string $body, float $canvasWidth = 0.0, float $canvasHeight = 0.0): array
    {
        $elements = [];
        $body = $this->stripUnwanted($body);

        if (preg_match_all('#<image\b([^>]*)/?>#i', $body, $imageMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($imageMatches[1] as $index => $attrsEntry) {
                $attrs = $attrsEntry[0];
                $href = $this->attrValue('<image ' . $attrs . '>', 'href') ?: $this->attrValue('<image ' . $attrs . '>', 'xlink:href');
                if ($href === null || !str_starts_with($href, 'data:image/')) {
                    continue;
                }

                [$mime, $base64] = $this->splitDataUri($href);
                $binary = base64_decode($base64, true);
                if ($binary === false) {
                    continue;
                }

                $elements[] = [
                    '_pos' => $imageMatches[0][$index][1],
                    '_type' => 'image',
                    'type' => 'image',
                    'x' => $this->resolveSvgLength((string) ($this->attrValue('<image ' . $attrs . '>', 'x') ?: '0'), 0.0),
                    'y' => $this->resolveSvgLength((string) ($this->attrValue('<image ' . $attrs . '>', 'y') ?: '0'), 0.0),
                    'width' => max(1.0, $this->resolveSvgLength((string) ($this->attrValue('<image ' . $attrs . '>', 'width') ?: '1'), $canvasWidth)),
                    'height' => max(1.0, $this->resolveSvgLength((string) ($this->attrValue('<image ' . $attrs . '>', 'height') ?: '1'), $canvasHeight)),
                    'mime' => $mime,
                    'binary' => $binary,
                ];
            }
        }

        if (preg_match_all('#<text\b([^>]*)>(.*?)</text>#is', $body, $textMatches, PREG_OFFSET_CAPTURE)) {
            $matchCount = count($textMatches[0]);
            for ($i = 0; $i < $matchCount; $i++) {
                $raw = (string) ($textMatches[2][$i][0] ?? '');
                $lines = [];
                if (preg_match_all('#<tspan\b[^>]*\bx="([^"]*)"[^>]*>(.*?)</tspan>#is', $raw, $tspanMatches)) {
                    foreach ($tspanMatches[2] as $line) {
                        $lines[] = $this->decodeEntities(trim((string) $line));
                    }
                } else {
                    $lines[] = $this->decodeEntities(trim(strip_tags($raw)));
                }

                $tag = '<text ' . $textMatches[1][$i][0] . '>';
                $x = (float) ($this->attrValue($tag, 'x') ?: 0);
                $y = (float) ($this->attrValue($tag, 'y') ?: 0);
                $fontSize = (float) ($this->attrValue($tag, 'font-size') ?: 32);
                $fill = (string) ($this->attrValue($tag, 'fill') ?: '#000000');
                $weight = (int) ((string) ($this->attrValue($tag, 'font-weight') ?: '400'));
                $weight = $weight >= 700 ? 700 : 400;

                $elements[] = [
                    '_pos' => $textMatches[0][$i][1],
                    '_type' => 'text',
                    'type' => 'text',
                    'x' => $x,
                    'y' => $y,
                    'font_size' => max(6.0, $fontSize),
                    'fill' => $this->normalizeColor($fill),
                    'weight' => $weight,
                    'lines' => $lines ?: [' '],
                ];
            }
        }

        if (preg_match_all('#<rect\b([^>]*)/?>#i', $body, $rectMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($rectMatches[1] as $index => $attrsEntry) {
                $attrs = $attrsEntry[0];
                $tag = '<rect ' . $attrs . '>';
                $rx = $this->resolveSvgLength((string) ($this->attrValue($tag, 'x') ?: '0'), 0.0);
                $ry = $this->resolveSvgLength((string) ($this->attrValue($tag, 'y') ?: '0'), 0.0);
                $rw = $this->resolveSvgLength((string) ($this->attrValue($tag, 'width') ?: '0'), $canvasWidth);
                $rh = $this->resolveSvgLength((string) ($this->attrValue($tag, 'height') ?: '0'), $canvasHeight);
                if ($rw <= 0 || $rh <= 0) {
                    continue;
                }
                $elements[] = [
                    '_pos' => $rectMatches[0][$index][1],
                    '_type' => 'rect',
                    'type' => 'rect',
                    'x' => $rx,
                    'y' => $ry,
                    'width' => $rw,
                    'height' => $rh,
                    'fill' => $this->normalizeColor((string) ($this->attrValue($tag, 'fill') ?: '#000000')),
                ];
            }
        }

        usort($elements, static function (array $a, array $b): int {
            return ($a['_pos'] ?? 0) <=> ($b['_pos'] ?? 0);
        });

        return array_map(static function (array $element): array {
            unset($element['_pos'], $element['_type']);
            return $element;
        }, $elements);
    }

    private function buildPageContent(array $elements, float $width, float $height): string
    {
        return $this->buildPageContentWithImages($elements, $width, $height, []);
    }

    private function renderRect(array $rect, float $height): string
    {
        [$r, $g, $b] = $this->colorToRgb($rect['fill']);
        $w = $rect['width'];
        $h = $rect['height'];
        $x = $rect['x'];
        $y = $rect['y'];
        return sprintf(
            "%s %s %s rg %s %s %s %s re f\n",
            $this->formatNumber($r),
            $this->formatNumber($g),
            $this->formatNumber($b),
            $this->formatNumber($x),
            $this->formatNumber($y),
            $this->formatNumber($w),
            $this->formatNumber($h)
        );
    }

    private function renderImage(array $image, float $height, int $index): string
    {
        return $this->renderImageWithRef($image, $height, '/I1 Do');
    }

    private function renderText(array $text, float $height): string
    {
        $pdf = '';
        $lineHeight = max(8.0, $text['font_size'] * 1.2);
        $count = count($text['lines']);
        $startY = $text['y'];
        [$r, $g, $b] = $this->colorToRgb($text['fill']);
        $font = $text['weight'] >= 700 ? '/F2' : '/F1';

        for ($i = 0; $i < $count; $i++) {
            $line = $text['lines'][$i];
            $y = $startY + ($i * $lineHeight);
            $pdf .= sprintf("BT %s %s Tf %s %s %s rg 1 0 0 -1 %s %s Tm (%s) Tj ET\n",
                $font,
                $this->formatNumber($text['font_size']),
                $this->formatNumber($r),
                $this->formatNumber($g),
                $this->formatNumber($b),
                $this->formatNumber($text['x']),
                $this->formatNumber($y),
                $this->escapePdfString($line)
            );
        }

        return $pdf;
    }

    private function buildImageObject(array $images): string
    {
        if (!$images) {
            return '<< /Type /XObject /Subtype /Form /BBox [0 0 1 1] /Length 0 >>';
        }

        $image = $images[0];
        $jpegBinary = $this->normalizeImageBinaryForPdf((string) ($image['mime'] ?? ''), (string) ($image['binary'] ?? ''));
        if ($jpegBinary === null) {
            return '<< /Type /XObject /Subtype /Form /BBox [0 0 1 1] /Length 0 >>';
        }

        [$width, $height] = $this->measureImage('jpeg', $jpegBinary);
        if ($width <= 0 || $height <= 0) {
            return '<< /Type /XObject /Subtype /Form /BBox [0 0 1 1] /Length 0 >>';
        }

        $dict = sprintf(
            '<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>',
            $width,
            $height,
            strlen($jpegBinary)
        );
        return $dict . "\nstream\n" . $jpegBinary . "\nendstream";
    }

    private function normalizeImageBinaryForPdf(string $mime, string $binary): ?string
    {
        $filter = $this->detectImageFormat($mime, $binary);
        if ($filter === 'jpeg') {
            return $binary;
        }
        if ($filter !== 'png' || !function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }

        $source = @imagecreatefromstring($binary);
        if (!$source) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        if ($width <= 0 || $height <= 0) {
            imagedestroy($source);
            return null;
        }

        $canvas = imagecreatetruecolor($width, $height);
        if (!$canvas) {
            imagedestroy($source);
            return null;
        }

        imagealphablending($canvas, true);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 90);
        $jpegBinary = (string) ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($source);

        return $jpegBinary !== '' ? $jpegBinary : null;
    }

    private function detectImageFormat(string $mime, string $binary): ?string
    {
        if ($mime === 'image/jpeg' || $mime === 'image/jpg' || str_starts_with($binary, "\xFF\xD8\xFF")) {
            return 'jpeg';
        }
        if ($mime === 'image/png' || str_starts_with($binary, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        return null;
    }

    private function measureImage(string $filter, string $binary): array
    {
        if ($filter === 'jpeg') {
            $i = 2;
            $len = strlen($binary);
            while ($i < $len) {
                if (ord($binary[$i]) !== 0xFF) {
                    return [0, 0];
                }
                $marker = ord($binary[$i + 1]);
                $seg = (ord($binary[$i + 2]) << 8) | ord($binary[$i + 3]);
                if (in_array($marker, [0xC0, 0xC1, 0xC2, 0xC3], true)) {
                    $height = (ord($binary[$i + 5]) << 8) | ord($binary[$i + 6]);
                    $width = (ord($binary[$i + 7]) << 8) | ord($binary[$i + 8]);
                    return [$width, $height];
                }
                $i += 2 + $seg;
            }
            return [0, 0];
        }

        if ($filter === 'png') {
            $pos = strpos($binary, 'IHDR');
            if ($pos === false) {
                return [0, 0];
            }
            $width = unpack('N', substr($binary, $pos + 4, 4))[1];
            $height = unpack('N', substr($binary, $pos + 8, 4))[1];
            return [$width, $height];
        }

        return [0, 0];
    }

    private function splitDataUri(string $uri): array
    {
        $parts = explode(',', $uri, 2);
        $meta = $parts[0] ?? '';
        $base64 = $parts[1] ?? '';
        $mime = 'image/png';
        if (preg_match('#data:(image/[\w.+-]+);base64#i', $meta, $matches)) {
            $mime = strtolower($matches[1]);
        }
        return [$mime, $base64];
    }

    private function normalizeColor(string $color): string
    {
        $color = trim($color);
        if ($color === '') {
            return '#000000';
        }
        if (str_starts_with($color, '#') && strlen($color) === 7) {
            return $color;
        }
        return '#000000';
    }

    private function colorToRgb(string $color): array
    {
        $color = $this->normalizeColor($color);
        $r = hexdec(substr($color, 1, 2)) / 255;
        $g = hexdec(substr($color, 3, 2)) / 255;
        $b = hexdec(substr($color, 5, 2)) / 255;
        return [$r, $g, $b];
    }

    private function assemble(array $objects): string
    {
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";

        $offsets = [0];
        $objectCount = count($objects);
        for ($i = 0; $i < $objectCount; $i++) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $objects[$i] . "\nendobj\n";
        }

        $xrefStart = strlen($pdf);
        $pdf .= "xref\n0 " . ($objectCount + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $objectCount; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . ($objectCount + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefStart}\n%%EOF";
        return $pdf;
    }

    private function formatNumber(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function escapePdfString(string $value): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
    }

    private function attrValue(string $tag, string $name): ?string
    {
        $pattern = '#\b' . preg_quote($name, '#') . '\s*=\s*("([^"]*)"|\'([^\']*)\')#i';
        if (preg_match($pattern, $tag, $matches)) {
            return $matches[2] !== '' ? $matches[2] : ($matches[3] ?? null);
        }
        return null;
    }

    private function resolveSvgLength(string $raw, float $fallback): float
    {
        $raw = trim($raw);
        if ($raw === '') {
            return $fallback;
        }
        if (str_ends_with($raw, '%')) {
            $percent = (float) substr($raw, 0, -1);
            return max(0.0, $percent / 100.0) * $fallback;
        }
        if (preg_match('/^([0-9]*\.?[0-9]+)(px|pt|em|rem|mm|cm)?$/i', $raw, $matches)) {
            $value = (float) $matches[1];
            $unit = strtolower($matches[2] ?? '');
            if ($unit === 'mm') {
                $value *= 2.83464567;
            } elseif ($unit === 'cm') {
                $value *= 28.3464567;
            }
            return $value;
        }
        if (is_numeric($raw)) {
            return (float) $raw;
        }
        return $fallback;
    }

    private function decodeEntities(string $value): string
    {
        return html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function stripUnwanted(string $body): string
    {
        $body = preg_replace('#<!--.*?-->#s', '', $body) ?? $body;
        return $body;
    }
}
