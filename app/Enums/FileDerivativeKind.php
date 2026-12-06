<?php

namespace App\Enums;

/**
 * Kind of a file derived from a stored file (D-310, D-420), stored in stored_file_derivatives.kind
 * (C8): the JPEG thumbnail of a slide, at most 480×270 pixels, for the step "Documento" on a tablet
 * (DM-05), and the JPEG quality 85 of a PNG slide at 1920×1080 for the PDF (D-310; F7-05b), made at
 * the first document that uses the slide and reused by the following ones.
 */
enum FileDerivativeKind: string
{
    case Thumbnail = 'thumbnail';
    case JpegQ85 = 'jpeg_q85';

    /**
     * Largest width and height of the derived image (the proportions of the original are kept).
     *
     * @return array{int, int}
     */
    public function box(): array
    {
        return match ($this) {
            self::Thumbnail => [480, 270],
            self::JpegQ85 => [1920, 1080],
        };
    }

    /**
     * Purpose of the derived file in stored_files.
     */
    public function purpose(): FilePurpose
    {
        return match ($this) {
            self::Thumbnail => FilePurpose::Thumbnail,
            self::JpegQ85 => FilePurpose::SlideJpeg,
        };
    }

    /**
     * Quality of the JPEG (0…100).
     */
    public function quality(): int
    {
        return match ($this) {
            self::Thumbnail => 80,
            self::JpegQ85 => 85,
        };
    }
}
