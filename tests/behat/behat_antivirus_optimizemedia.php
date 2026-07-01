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

// NOTE: No MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

use Behat\Mink\Exception\ExpectationException;

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat steps for optimized media upload.
 *
 * @package    antivirus_optimizemedia
 * @copyright  2026 Petr Skoda
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_antivirus_optimizemedia extends behat_base {
    /**
     * Check image size
     *
     * @Given I inspect image :image size to be :width x :height
     *
     * @param string $selector
     * @param int $width
     * @param int $height
     */
    public function i_inspect_image_size(string $selector, int $width, int $height) {
        $css = json_encode($selector); // Safely quote for JS.

        // NaturalWidth is 0 until the file is decoded, so spin until it's
        // loaded rather than reading too early.
        $size = $this->spin(function () use ($css) {
            $js = <<<JS
                  (function() {
                      const img = document.querySelector($css)
                      if (!img) {
                          return null;
                      }
                      if (!img.complete || img.naturalWidth === 0) {
                          return null;
                      }
                      return img.naturalWidth + 'x' + img.naturalHeight;
                  })()
  JS;
            // Spin retries while this is falsy; succeeds on a non-empty string.
            return $this->evaluate_script($js) ?: false;
        }, [], behat_base::get_extended_timeout());

        $expected = "{$width}x{$height}";
        if ($size !== $expected) {
            throw new ExpectationException(
                "Image '$selector' real size is $size, expected $expected",
                $this->getSession()
            );
        }
    }

    /**
     * Click add File activity
     *
     * @Given I click to open File new activity chooser
     */
    public function click_to_open_activty_chooser(): void {
        $this->execute('behat_general::i_click_on', ['.btn.add-content', 'css_element']);
        if (get_config('version' >= 2026042000)) {
            $this->execute('behat_general::i_click_on', ['.section-modchooser', 'css_element']);
        }
        $this->execute(
            'behat_general::i_click_on_in_the',
            ["File", "link", "Add an activity or resource", "dialogue"]
        );
        if (get_config('version' >= 2026042000)) {
            $this->execute(
                'behat_general::i_click_on_in_the',
                [".addoption", "css_element", "Add an activity or resource", "dialogue"]
            );
        }
    }
}
