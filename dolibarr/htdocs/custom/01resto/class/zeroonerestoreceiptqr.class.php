<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * "Thank you / follow us" QR code printed at the bottom of the ESC/POS cash receipt.
 * The QR is printed as a raster image, so it works on printers without native QR support.
 */
class ZeroOneRestoReceiptQr
{
    const CONST_URL = 'ZEROONERESTO_RECEIPT_QR_URL';
    const CONST_CAPTION = 'ZEROONERESTO_RECEIPT_QR_CAPTION';
    const MAX_URL_LENGTH = 500;
    const MAX_CAPTION_LENGTH = 120;

    /**
     * Validate a web link for the receipt QR.
     * @param string $url Raw link typed by the administrator.
     * @return string Trimmed link, or an empty string to disable the QR.
     * @throws RuntimeException When the link is not a valid http(s) URL.
     */
    public static function normalizeUrl($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        if (strlen($url) > self::MAX_URL_LENGTH || !preg_match('~^https?://[^\s/$.?#][^\s]*$~i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('RestoReceiptQrInvalidUrl');
        }
        return $url;
    }

    /**
     * Clean the caption printed above the QR (single line, no control characters).
     * @param string $caption Raw caption.
     * @return string Clean caption, possibly empty.
     */
    public static function normalizeCaption($caption)
    {
        $caption = preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $caption);
        $caption = trim(preg_replace('/\s+/u', ' ', $caption));
        if (function_exists('mb_substr')) {
            return mb_substr($caption, 0, self::MAX_CAPTION_LENGTH, 'UTF-8');
        }
        return substr($caption, 0, self::MAX_CAPTION_LENGTH);
    }

    /**
     * Build the QR module matrix.
     * @param string $url Content to encode.
     * @return array<int,array<int,int>> Rows of 0/1 modules.
     * @throws RuntimeException When the QR cannot be encoded.
     */
    public static function matrix($url)
    {
        require_once DOL_DOCUMENT_ROOT.'/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
        // Level M: robust enough for thermal printing while keeping the code small.
        $barcode = new TCPDF2DBarcode($url, 'QRCODE,M');
        $array = $barcode->getBarcodeArray();
        if (empty($array['num_rows']) || empty($array['num_cols']) || empty($array['bcode'])) {
            throw new RuntimeException('RestoQrEncodingError');
        }
        return $array['bcode'];
    }

    /**
     * Render the matrix as a black and white GD image with a quiet zone.
     * @param array<int,array<int,int>> $matrix QR modules.
     * @param int $scale Printer dots per module.
     * @return GdImage|resource GD image.
     * @throws RuntimeException When GD is missing.
     */
    public static function image($matrix, $scale = 6)
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('RestoQrEncodingError');
        }
        $margin = 4;
        $count = count($matrix);
        $size = ($count + 2 * $margin) * $scale;
        $image = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $cell) {
                if ($cell) {
                    $left = ($x + $margin) * $scale;
                    $top = ($y + $margin) * $scale;
                    imagefilledrectangle($image, $left, $top, $left + $scale - 1, $top + $scale - 1, $black);
                }
            }
        }
        return $image;
    }

    /**
     * Module size in printer dots so the QR stays about 45 mm wide on 80 mm paper and fits 58 mm paper.
     * @param int $modules QR width in modules (without quiet zone).
     * @param int $charsPerLine Configured characters per line (48 on 80 mm, 32 on 58 mm).
     * @return int Dots per module.
     */
    public static function scale($modules, $charsPerLine)
    {
        $maxDots = $charsPerLine <= 32 ? 300 : 360;
        return max(2, min(8, intdiv($maxDots, $modules + 8)));
    }

    /**
     * Print the caption and the QR on the ESC/POS printer.
     * @param \Mike42\Escpos\Printer $printer Native printer.
     * @param string $url Link to encode.
     * @param string $caption Text printed above the QR.
     * @param int $charsPerLine Characters per line of the receipt.
     * @return void
     */
    public static function render($printer, $url, $caption, $charsPerLine)
    {
        $matrix = self::matrix($url);
        $image = self::image($matrix, self::scale(count($matrix), $charsPerLine));
        $escposImage = new \Mike42\Escpos\GdEscposImage();
        $escposImage->readImageFromGdResource($image);
        imagedestroy($image);
        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
        if ($caption !== '') {
            $printer->setEmphasis(true);
            $printer->text($caption."\n");
            $printer->setEmphasis(false);
        }
        $printer->bitImage($escposImage);
        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
    }
}
