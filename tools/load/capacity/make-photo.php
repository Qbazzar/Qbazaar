<?php

// A phone-sized JPEG (about 1 MB) for the upload scenario: noise does not compress, like a real photo.
//   php make-photo.php /path/photo.jpg

$target = $argv[1] ?? null;
if ($target === null) {
    fwrite(STDERR, "usage: php make-photo.php /path/photo.jpg\n");
    exit(2);
}

mt_srand(974);
$image = imagecreatetruecolor(1600, 1200);
for ($y = 0; $y < 1200; $y += 4) {
    for ($x = 0; $x < 1600; $x += 4) {
        $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
        imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, $color);
    }
}
imagejpeg($image, $target, 88);
printf("%s: %d bytes\n", $target, filesize($target));
