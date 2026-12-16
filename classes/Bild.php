<?php
// classes/Bild.php
// Bilder laden, drehen (EXIF), verkleinern, als JPG speichern, Logo-Rand entfernen – mit GD.

class Bild {

    /** Bild laden (JPG/PNG/WebP/GIF), EXIF-Drehung korrigieren. Liefert ein GD-Bild oder null. */
    public static function laden(string $pfad) {
        $info = @getimagesize($pfad);
        if (!$info) return null;
        $bild = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($pfad),
            IMAGETYPE_PNG  => @imagecreatefrompng($pfad),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($pfad) : false,
            IMAGETYPE_GIF  => @imagecreatefromgif($pfad),
            default        => false,
        };
        if (!$bild) return null;
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($pfad);
            $drehung = match ((int)($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($drehung) $bild = imagerotate($bild, $drehung, 0);
        }
        return $bild;
    }

    /** Auf höchstens $max Pixel Kantenlänge verkleinern (Durchsichtigkeit bleibt) */
    public static function verkleinern($bild, int $max) {
        $w = imagesx($bild); $h = imagesy($bild);
        if ($w <= $max && $h <= $max) return $bild;
        $f = min($max / $w, $max / $h);
        $nw = (int)round($w * $f); $nh = (int)round($h * $f);
        $ziel = imagecreatetruecolor($nw, $nh);
        imagealphablending($ziel, false);
        imagesavealpha($ziel, true);
        imagecopyresampled($ziel, $bild, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $ziel;
    }

    /** Als JPG speichern (durchsichtige Flächen werden weiß) */
    public static function alsJpg($bild, string $ziel, int $qualitaet = 82): bool {
        if (!is_dir(dirname($ziel)) && !@mkdir(dirname($ziel), 02775, true)) return false;
        $w = imagesx($bild); $h = imagesy($bild);
        $hg = imagecreatetruecolor($w, $h);
        imagefill($hg, 0, 0, imagecolorallocate($hg, 255, 255, 255));
        imagecopy($hg, $bild, 0, 0, 0, 0, $w, $h);
        imageinterlace($hg, true);
        return @imagejpeg($hg, $ziel, $qualitaet);
    }

    /** Weißen bzw. durchsichtigen Rand abschneiden und quadratisch machen (Logo füllt dann den Kreis) */
    public static function randWeg($bild, bool $weisserHintergrund) {
        $zugeschnitten = $weisserHintergrund
            ? @imagecropauto($bild, IMG_CROP_THRESHOLD, 0.2, 0xFFFFFF)
            : @imagecropauto($bild, IMG_CROP_TRANSPARENT);
        if ($zugeschnitten) $bild = $zugeschnitten;
        $w = imagesx($bild); $h = imagesy($bild);
        $groesse = (int)round(max($w, $h) * 1.04);
        $quadrat = imagecreatetruecolor($groesse, $groesse);
        imagealphablending($quadrat, false);
        imagesavealpha($quadrat, true);
        imagefill($quadrat, 0, 0, $weisserHintergrund ? imagecolorallocate($quadrat, 255, 255, 255) : imagecolorallocatealpha($quadrat, 0, 0, 0, 127));
        imagealphablending($quadrat, true);
        imagecopy($quadrat, $bild, (int)(($groesse - $w) / 2), (int)(($groesse - $h) / 2), 0, 0, $w, $h);
        return $quadrat;
    }
}
