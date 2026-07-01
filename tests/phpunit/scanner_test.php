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

namespace antivirus_optimizemedia\phpunit;

use antivirus_optimizemedia\scanner;

/**
 * Tests for optimized media upload class.
 *
 * @package    antivirus_optimizemedia
 * @copyright  2026 Petr Skoda
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \antivirus_optimizemedia\scanner
 */
final class scanner_test extends \advanced_testcase {
    /**
     * Test setup
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    public function test_config(): void {
        $this->assertSame('1320', get_config('antivirus_optimizemedia', 'image_maxlongside_px'));
        $this->assertSame('85', get_config('antivirus_optimizemedia', 'image_quality'));

        $scanner = new scanner();
        $this->assertSame('1320', $scanner->get_config('image_maxlongside_px'));
        $this->assertSame('85', $scanner->get_config('image_quality'));

        set_config('image_maxlongside_px', 100, 'antivirus_optimizemedia');
        set_config('image_quality', 65, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertSame('100', $scanner->get_config('image_maxlongside_px'));
        $this->assertSame('65', $scanner->get_config('image_quality'));
    }

    public function test_is_configured(): void {
        $scanner = new scanner();
        $this->assertTrue($scanner->is_configured());

        set_config('image_maxlongside_px', 1, 'antivirus_optimizemedia');
        set_config('image_quality', 1, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertTrue($scanner->is_configured());

        set_config('image_maxlongside_px', 10000, 'antivirus_optimizemedia');
        set_config('image_quality', 100, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertTrue($scanner->is_configured());

        set_config('image_maxlongside_px', 0, 'antivirus_optimizemedia');
        set_config('image_quality', 65, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertFalse($scanner->is_configured());

        set_config('image_maxlongside_px', 1000, 'antivirus_optimizemedia');
        set_config('image_quality', 0, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertFalse($scanner->is_configured());

        set_config('image_maxlongside_px', 1000, 'antivirus_optimizemedia');
        set_config('image_quality', -1, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertFalse($scanner->is_configured());

        set_config('image_maxlongside_px', 1000, 'antivirus_optimizemedia');
        set_config('image_quality', 101, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertFalse($scanner->is_configured());

        unset_config('image_maxlongside_px', 'antivirus_optimizemedia');
        set_config('image_quality', 85, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertFalse($scanner->is_configured());

        set_config('image_maxlongside_px', 1320, 'antivirus_optimizemedia');
        unset_config('image_quality', 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertFalse($scanner->is_configured());
    }

    /**
     * List of fixtures for image resizing tests.
     *
     * @return array[]
     */
    public static function scan_files(): array {
        return [
            [1320, '1000x4000.gif', 1000, 4000, 330, 1320],
            [1320, '1000x4000.jpeg', 1000, 4000, 330, 1320],
            [1320, '1000x4000.jpg', 1000, 4000, 330, 1320],
            [1320, '1000x4000.png', 1000, 4000, 330, 1320],
            [1320, '1000x4000.webp', 1000, 4000, 330, 1320],
            [1320, '4000x2000.gif', 4000, 2000, 1320, 660],
            [1320, '4000x2000.jpeg', 4000, 2000, 1320, 660],
            [1320, '4000x2000.jpg', 4000, 2000, 1320, 660],
            [1320, '4000x2000.png', 4000, 2000, 1320, 660],
            [1320, '4000x2000.webp', 4000, 2000, 1320, 660],
            [5000, '1000x4000.gif', 1000, 4000, 1000, 4000], // Not changed.
        ];
    }

    /**
     * Test autoamtic image scaling.
     *
     * @dataProvider scan_files
     *
     * @param int $maxsize
     * @param string $image
     * @param int $width
     * @param int $height
     * @param int $newwidth
     * @param int $newheight
     * @return void
     */
    public function test_scan_file_images(
        int $maxsize,
        string $image,
        int $width,
        int $height,
        int $newwidth,
        int $newheight
    ): void {
        set_config('image_maxlongside_px', $maxsize, 'antivirus_optimizemedia');
        $scanner = new scanner();
        $this->assertTrue($scanner->is_configured());

        $imagefile = $this->clone_file(__DIR__ . '/../fixtures/' . $image);
        $this->assertSame([$width, $height], $this->get_image_size($imagefile));
        $imagename = basename($imagefile);
        $hash = sha1_file($imagefile);
        $this->assertSame(0, $scanner->scan_file($imagefile, $imagename));
        $this->assertSame([$newwidth, $newheight], $this->get_image_size($imagefile));

        if ($height === $newheight && $width === $newwidth) {
            $this->assertSame($hash, sha1_file($imagefile));
        }
    }

    public function test_scan_non_image(): void {
        $scanner = new scanner();
        $this->assertTrue($scanner->is_configured());

        $otherfile = $this->clone_file(__DIR__ . '/../fixtures/unoptimizable.tar.gz');
        $hash = sha1_file($otherfile);
        $filename = basename($otherfile);
        $this->assertSame(0, $scanner->scan_file($otherfile, $filename));
        $this->assertSame($hash, sha1_file($otherfile));

        $otherfile = $this->clone_file(__DIR__ . '/../fixtures/unoptimizable.txt');
        $hash = sha1_file($otherfile);
        $filename = basename($otherfile);
        $this->assertSame(0, $scanner->scan_file($otherfile, $filename));
        $this->assertSame($hash, sha1_file($otherfile));
    }

    public function test_scan_ignore_filedir(): void {
        $scanner = new scanner();
        $this->assertTrue($scanner->is_configured());

        $otherfile = $this->clone_file(__DIR__ . '/../fixtures/7f8c1a389a3e5a146deb749edeab86f15a0e204b');
        $hash = sha1_file($otherfile);
        $this->assertSame($hash, sha1_file(__DIR__ . '/../fixtures/1000x4000.gif'));
        $filename = basename($otherfile);
        $this->assertSame(0, $scanner->scan_file($otherfile, 'image.gif'));
        $this->assertSame($hash, sha1_file($otherfile));
    }

    /**
     * Copy file to a new temporary file for testing.
     *
     * @param string $sourcefile
     * @return string
     */
    public function clone_file(string $sourcefile): string {
        $dir = make_request_directory();
        $file = $dir . '/' . basename($sourcefile);
        copy($sourcefile, $file);
        $this->assertFileExists($file);
        return $file;
    }

    /**
     * Get image size.
     *
     * @param string $filepath
     * @return array [width, height]
     */
    public static function get_image_size(string $filepath): array {
        $info = getimagesize($filepath);
        return [$info[0], $info[1]];
    }
}
