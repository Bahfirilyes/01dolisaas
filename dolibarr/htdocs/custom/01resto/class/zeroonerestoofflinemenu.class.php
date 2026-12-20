<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** A self-contained text menu: the QR payload is the menu, never a URL. */
class ZeroOneRestoOfflineMenu
{
    const MAX_BYTES = 2000;

    public static function normalize($text)
    {
        if (!mb_check_encoding($text, 'UTF-8')) throw new RuntimeException('RestoQrInvalidText');
        $text = trim(str_replace(array("\r\n", "\r"), "\n", $text));
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        if ($text === '') throw new RuntimeException('RestoQrEmpty');
        if (preg_match('~^https?://\S+$~i', $text)) throw new RuntimeException('RestoQrTextOnly');
        if (strlen($text) > self::MAX_BYTES) throw new RuntimeException('RestoQrTooLong');
        return $text;
    }

    public static function catalogText($db, $seller, $buyer, $currency)
    {
        require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
        $result = $db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'product WHERE entity IN ('.getEntity('product').') AND tosell=1 ORDER BY label,ref,rowid');
        if (!$result) throw new RuntimeException('RestoQrCatalogError');
        $title = trim(html_entity_decode(strip_tags($seller->name), ENT_QUOTES, 'UTF-8'));
        $lines = array($title, 'MENU', '');
        $count = 0;
        while ($row = $db->fetch_object($result)) {
            $product = new Product($db);
            if ($product->fetch($row->rowid) <= 0) throw new RuntimeException('RestoQrCatalogError');
            $price = $product->getSellPrice($seller, $buyer, 0);
            if (!isset($price['pu_ttc']) || !is_numeric($price['pu_ttc'])) throw new RuntimeException('RestoQrCatalogError');
            $label = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($product->label), ENT_QUOTES, 'UTF-8'));
            $amount = price($price['pu_ttc'], 0, '', 0, 0, 2);
            $amount = html_entity_decode(strip_tags($amount), ENT_QUOTES, 'UTF-8');
            $lines[] = trim($label).' : '.$amount.' '.$currency;
            $count++;
        }
        if (!$count) throw new RuntimeException('RestoQrNoProducts');
        return implode("\n", $lines);
    }

    public static function encode($text)
    {
        $text = self::normalize($text);
        require_once DOL_DOCUMENT_ROOT.'/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
        $barcode = new TCPDF2DBarcode($text, 'QRCODE,M');
        $matrix = $barcode->getBarcodeArray();
        if (empty($matrix['num_rows']) || empty($matrix['num_cols']) || empty($matrix['bcode'])) throw new RuntimeException('RestoQrEncodingError');
        if (!function_exists('imagecreatetruecolor')) throw new RuntimeException('RestoQrEncodingError');
        // Opaque white background and a four-module quiet zone for scanning/printing.
        $scale = 6;
        $margin = 4;
        $width = ($matrix['num_cols'] + 2 * $margin) * $scale;
        $height = ($matrix['num_rows'] + 2 * $margin) * $scale;
        $image = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);
        foreach ($matrix['bcode'] as $y => $row) {
            foreach ($row as $x => $cell) {
                if ($cell) {
                    $left = ($x + $margin) * $scale;
                    $top = ($y + $margin) * $scale;
                    imagefilledrectangle($image, $left, $top, $left + $scale - 1, $top + $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        return array('text' => $text, 'png' => $png, 'bytes' => strlen($text), 'modules' => (int) $matrix['num_cols']);
    }
}
