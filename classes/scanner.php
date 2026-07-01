<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Media optimization integration that hooks into the antivirus chain during upload.
 *
 * @package    antivirus_optimizemedia
 * @copyright  2026 Niels Gandraß <niels@gandrass.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace antivirus_optimizemedia;

// phpcs:ignore
defined('MOODLE_INTERNAL') || die();


/**
 * Media optimization integration that hooks into the antivirus chain during upload.
 *
 * @package    antivirus_optimizemedia
 * @copyright  2026 Niels Gandraß <niels@gandrass.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scanner extends \core\antivirus\scanner {
    /**
     * Are the necessary antivirus settings configured?
     *
     * @return bool True if all necessary config settings been entered
     * @throws \coding_exception
     */
    public function is_configured() {
        // Image maximum pixel long side.
        if (
            !is_number($this->get_config('image_maxlongside_px')) ||
            $this->get_config('image_maxlongside_px') < 1
        ) {
            return false;
        }

        // Image quality.
        if (
            !is_number($this->get_config('image_quality')) ||
            $this->get_config('image_quality') < 0 ||
            $this->get_config('image_quality') > 100
        ) {
            return false;
        }

        return true;
    }

    /**
     * Scan file.
     *
     * This method is normally called from antivirus manager (\core\antivirus\manager::scan_file).
     *
     * @param string $file Full path to the file.
     * @param string $filename Name of the file (could be different from physical file if temp file is used).
     * @return int Scanning result constant.
     * @throws \coding_exception
     */
    public function scan_file($file, $filename) {
        if (!is_readable($file)) {
            // This should not happen.
            debugging('File is not readable.');
            return self::SCAN_RESULT_ERROR;
        }

        // Detect mime type.
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimetype = strtolower(trim($finfo->file($file))) ?: null;

        // Handle images.
        $supportedimagemimes = [
            'image/jpeg',
            'image/pjpeg',
            'image/gif',
            'image/png',
            'image/x-png',
            'image/webp',
        ];

        if (in_array($mimetype, $supportedimagemimes)) {
            $maxlongside = (int) $this->get_config('image_maxlongside_px');
            $this->image_optimize($file, $maxlongside);
        }

        return self::SCAN_RESULT_OK;
    }

    /**
     * Downscale an uploaded image in-place so its long side does not exceed $maxlongside pixels.
     *
     * Non-image files and images that already fit within the limit are left untouched.
     * Supported formats: JPEG, PNG, GIF, WebP (requires the GD extension).
     *
     * @param string $filepath Absolute path to the temp file to inspect / rewrite.
     * @param int $maxlongside Maximum allowed width or height in pixels.
     * @throws \coding_exception
     */
    protected function image_optimize(string $filepath, int $maxlongside): void {
        // Check image and get dimensions.
        $info = @getimagesize($filepath);
        if ($info === false) {
            return; // Not a recognised image — leave unchanged.
        }

        [$width, $height, $imagetype] = $info;
        if (max($width, $height) <= $maxlongside) {
            return; // Already within the limit.
        }

        // Calculate target image scaling.
        $scale = $maxlongside / max($width, $height);
        $newwidth = max(1, (int) round($width * $scale));
        $newheight = max(1, (int) round($height * $scale));

        // Prepare GD resources for conversion.
        $src = $this->image_create_gd_from_file($filepath, $imagetype);
        if (!$src) {
            return; // Format not supported by GD — leave unchanged.
        }

        $dst = imagecreatetruecolor($newwidth, $newheight);
        if (!$dst) {
            imagedestroy($src);
            return;
        }

        // Resize image in-place.
        try {
            // Preserve alpha/transparency channel for PNG, GIF and WebP.
            if (in_array($imagetype, [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $newwidth, $newheight, $transparent);
            }

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newwidth, $newheight, $width, $height);
            $this->image_write_gd_to_file($dst, $filepath, $imagetype);
        } finally {
            // Cleanup.
            imagedestroy($dst);
            imagedestroy($src);
        }
    }

    /**
     * Create a GD image resource from a file, using the supplied IMAGETYPE_* constant.
     *
     * @param string $filepath
     * @param int    $imagetype  One of the PHP IMAGETYPE_* constants.
     * @return \GdImage|false
     */
    protected function image_create_gd_from_file(string $filepath, int $imagetype): \GdImage|bool {
        return match ($imagetype) {
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($filepath) : false,
            IMAGETYPE_PNG => function_exists('imagecreatefrompng') ? @imagecreatefrompng($filepath) : false,
            IMAGETYPE_GIF => function_exists('imagecreatefromgif') ? @imagecreatefromgif($filepath) : false,
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filepath) : false,
            default => false,
        };
    }

    /**
     * Write a GD image resource back to disk at $filepath, re-encoding it to match $imagetype.
     *
     * @param \GdImage $image
     * @param string $filepath
     * @param int $imagetype One of the PHP IMAGETYPE_* constants.
     * @return bool true on success.
     * @throws \coding_exception
     */
    protected function image_write_gd_to_file($image, string $filepath, int $imagetype): bool {
        return match ($imagetype) {
            IMAGETYPE_JPEG => function_exists('imagejpeg') && @imagejpeg(
                $image,
                $filepath,
                (int) $this->get_config('image_quality')
            ),
            IMAGETYPE_WEBP => function_exists('imagewebp') && @imagewebp(
                $image,
                $filepath,
                (int)$this->get_config('image_quality')
            ),
            IMAGETYPE_PNG => function_exists('imagepng') && @imagepng($image, $filepath, 9),
            IMAGETYPE_GIF => function_exists('imagegif') && @imagegif($image, $filepath),
            default => false,
        };
    }
}
