<?php
// Generates optimized web logo assets from the supplied brand mark.
// Usage: php bin/optimize-logo.php "path/to/logo.png"
$src = $argv[1] ?? dirname(__DIR__) . '/Khaleefah Reload Tech Logo.png';
if (!is_file($src)) { fwrite(STDERR, "Logo source not found: $src\n"); exit(1); }
$im = imagecreatefrompng($src);
$w = imagesx($im); $h = imagesy($im);
$out = dirname(__DIR__) . '/public/assets/img/';
@mkdir($out, 0775, true);
$sizes = [['logo.png', 512], ['logo-sm.png', 192], ['favicon.png', 64]];
foreach ($sizes as [$name, $n]) {
    $dst = imagecreatetruecolor($n, $n);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $im, 0, 0, 0, 0, $n, $n, $w, $h);
    imagepng($dst, $out . $name, 9);
    imagedestroy($dst);
}
$w2 = 640; $h2 = (int) round($h * ($w2 / $w));
$dst = imagecreatetruecolor($w2, $h2);
imagealphablending($dst, false); imagesavealpha($dst, true);
imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
imagecopyresampled($dst, $im, 0, 0, 0, 0, $w2, $h2, $w, $h);
imagewebp($dst, $out . 'logo.webp', 86);
imagedestroy($dst);
// Keep a 512px copy of the master mark at the project root too (lossless compression).
imagepng(imagescale($im, 512, 512, IMG_BICUBIC), $out . 'logo-512.png', 9);
imagedestroy($im);
echo "Logo assets optimized:\n";
foreach (glob($out . '*') as $f) { echo ' - ' . basename($f) . ' (' . round(filesize($f) / 1024, 1) . " KB)\n"; }
