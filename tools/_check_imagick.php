<?php
echo 'imagick=' . (extension_loaded('imagick') ? 'yes' : 'no') . PHP_EOL;
echo 'gd=' . (extension_loaded('gd') ? 'yes' : 'no') . PHP_EOL;
if (extension_loaded('imagick')) {
    $i = new Imagick();
    $formats = $i->queryFormats('PDF');
    echo 'pdf_formats=' . (empty($formats) ? 'none' : implode(',', $formats)) . PHP_EOL;
}
$gs = [];
foreach (['gs', 'gswin64c', 'gswin32c'] as $bin) {
    $out = [];
    $code = 0;
    @exec($bin . ' --version 2>&1', $out, $code);
    if ($code === 0 || !empty($out)) {
        $gs[$bin] = implode(' ', array_slice($out, 0, 1));
    }
}
echo 'ghostscript=' . (empty($gs) ? 'not_found_in_path' : json_encode($gs, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
