<?php

declare(strict_types=1);

namespace App\Services\Media;

/**
 * Tells from a photo's container structure alone whether it carries metadata
 * (EXIF, GPS, XMP, IPTC, comments, text chunks) or data appended after the
 * image, without decoding a pixel, so an upload request can afford it.
 * Anything it cannot read counts as carrying metadata: the queued strip
 * decides then.
 */
class PhotoMetadataInspector
{
    // libgd signs every JPEG it writes, including the ones this API re-encodes.
    private const string GD_COMMENT = 'CREATOR: gd-jpeg';

    private const array PNG_METADATA_CHUNKS = ['tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME'];

    private const array WEBP_METADATA_CHUNKS = ['EXIF', 'XMP '];

    public function isClean(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        try {
            $header = (string) fread($handle, 12);

            return match (true) {
                str_starts_with($header, "\xFF\xD8") => $this->jpegIsClean($handle),
                str_starts_with($header, "\x89PNG\r\n\x1A\n") => $this->pngIsClean($handle),
                str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP' => $this->webpIsClean($handle, $header),
                default => false,
            };
        } finally {
            fclose($handle);
        }
    }

    /**
     * Walks the segments up to the image data: APP1 to APP15 (EXIF, XMP,
     * ICC, IPTC...) and foreign comments are metadata, and so is anything
     * after the end-of-image marker (motion photo clips, vendor trailers).
     *
     * @param resource $handle
     */
    private function jpegIsClean($handle): bool
    {
        fseek($handle, 2);

        while (true) {
            $marker = $this->nextJpegMarker($handle);

            if ($marker === null) {
                return false;
            }

            // Start of scan: the pixels follow, so check the file's tail.
            if ($marker === 0xDA) {
                return $this->jpegEndsAtEndOfImage($handle);
            }

            // Standalone markers carry no length.
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;
            }

            $length = $this->readUnsigned($handle, 2, 'n');

            if ($length === null || $length < 2 || ($marker >= 0xE1 && $marker <= 0xEF)) {
                return false;
            }

            if ($marker === 0xFE && $length > 2) {
                if (! str_starts_with((string) fread($handle, $length - 2), self::GD_COMMENT)) {
                    return false;
                }

                continue;
            }

            fseek($handle, $length - 2, SEEK_CUR);
        }
    }

    /**
     * @param resource $handle
     */
    private function nextJpegMarker($handle): ?int
    {
        if (fread($handle, 1) !== "\xFF") {
            return null;
        }

        // Any number of 0xFF fill bytes may precede the marker code.
        do {
            $byte = fread($handle, 1);
        } while ($byte === "\xFF");

        return $byte === false || $byte === '' ? null : ord($byte);
    }

    /**
     * @param resource $handle
     */
    private function jpegEndsAtEndOfImage($handle): bool
    {
        return fseek($handle, -2, SEEK_END) === 0 && fread($handle, 2) === "\xFF\xD9";
    }

    /**
     * @param resource $handle
     */
    private function pngIsClean($handle): bool
    {
        fseek($handle, 8);

        while (true) {
            $length = $this->readUnsigned($handle, 4, 'N');
            $type = (string) fread($handle, 4);

            if ($length === null || strlen($type) !== 4 || in_array($type, self::PNG_METADATA_CHUNKS, true)) {
                return false;
            }

            // Skip the data and the CRC.
            if (fseek($handle, $length + 4, SEEK_CUR) !== 0) {
                return false;
            }

            if ($type === 'IEND') {
                return $this->atEnd($handle);
            }
        }
    }

    /**
     * @param resource $handle
     */
    private function webpIsClean($handle, string $header): bool
    {
        $riffSize = unpack('V', substr($header, 4, 4));
        $end = 8 + (is_array($riffSize) && is_int($riffSize[1] ?? null) ? $riffSize[1] : 0);

        while ((int) ftell($handle) < $end) {
            $type = (string) fread($handle, 4);
            $size = $this->readUnsigned($handle, 4, 'V');

            if (strlen($type) !== 4 || $size === null || in_array($type, self::WEBP_METADATA_CHUNKS, true)) {
                return false;
            }

            // Chunks are padded to an even size.
            if (fseek($handle, $size + ($size % 2), SEEK_CUR) !== 0) {
                return false;
            }
        }

        return (int) ftell($handle) === $end && $this->atEnd($handle);
    }

    /**
     * @param resource $handle
     */
    private function atEnd($handle): bool
    {
        $rest = fread($handle, 1);

        return $rest === '' || $rest === false;
    }

    /**
     * @param resource $handle
     * @param int<1, max> $bytes
     */
    private function readUnsigned($handle, int $bytes, string $format): ?int
    {
        $raw = fread($handle, $bytes);

        if ($raw === false || strlen($raw) !== $bytes) {
            return null;
        }

        $value = unpack($format, $raw);

        return is_array($value) && is_int($value[1] ?? null) ? $value[1] : null;
    }
}
