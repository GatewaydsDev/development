<?php

namespace App\Services\Documents;

class PdfPageImageRenderer
{
    public function render(string $pdfPath, int $page, string $destination): ?string
    {
        if (! extension_loaded('imagick') || ! class_exists(\Imagick::class) || ! is_file($pdfPath)) {
            return null;
        }

        $dpi = max(72, (int) config('takeoffs.analysis_dpi', 150));

        try {
            $image = new \Imagick;
            $image->setResolution($dpi, $dpi);
            $image->readImage($pdfPath.'['.max(0, $page - 1).']');
            $image->setImageFormat('png');
            $image->setImageBackgroundColor('white');
            $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            $flattened = $image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            $directory = dirname($destination);

            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            $flattened->writeImage($destination);
            $flattened->clear();
            $image->clear();

            return is_file($destination) ? $destination : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
