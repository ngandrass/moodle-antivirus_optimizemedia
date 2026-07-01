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

/**
 * Media optimization integration that hooks into the antivirus chain during upload.
 *
 * @package    antivirus_optimizemedia
 * @copyright  2026 Niels Gandraß <niels@gandrass.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scanner extends \core\antivirus\scanner {
    /**
     * Are the necessary antivirus settings configured?
     *
     * @return bool True if all necessary config settings been entered
     * @throws \coding_exception
     */
    public function is_configured(): bool {
        if (
            !isset($this->config->image_maxlongside_px) ||
            !isset($this->config->image_quality)
        ) {
            // No settings saved yet, we are likely in the middle of upgrade.
            return false;
        }

        // Image maximum pixel long side.
        if (
            $this->get_config('image_maxlongside_px') < 1
        ) {
            return false;
        }

        // Image quality.
        if (
            $this->get_config('image_quality') < 1 ||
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
    public function scan_file($file, $filename): int {
        global $SCRIPT;

        if (!is_readable($file) || !$this->is_configured()) {
            // Completely ignore invalid files here or any other problems.
            return self::SCAN_RESULT_OK;
        }

        if (preg_match('/^[a-fA-F0-9]{40}$/', basename($file))) {
            // Ignore anything that looks like sha1 hash
            // to prevent modification of filedir files!
            return self::SCAN_RESULT_OK;
        }

        if (!PHPUNIT_TEST) {
            // Modify only files coming through repositories.
            if (
                !str_starts_with($SCRIPT, '/repository/') &&
                $SCRIPT !== '/course/dndupload.php'
            ) {
                return self::SCAN_RESULT_OK;
            }
        }

        // Detect mime type.
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimetype = strtolower(trim($finfo->file($file)));
        if (!$mimetype) {
            return self::SCAN_RESULT_OK;
        }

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
     * @return \GdImage|null
     */
    protected function image_create_gd_from_file(string $filepath, int $imagetype): ?\GdImage {
        return match ($imagetype) {
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($filepath) : null,
            IMAGETYPE_PNG => function_exists('imagecreatefrompng') ? @imagecreatefrompng($filepath) : null,
            IMAGETYPE_GIF => function_exists('imagecreatefromgif') ? @imagecreatefromgif($filepath) : null,
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($filepath) : null,
            default => null,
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
