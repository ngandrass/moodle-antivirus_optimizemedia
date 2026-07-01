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
 * Media optimizer admin settings.
 *
 * @package    antivirus_optimizemedia
 * @copyright  2026 Niels Gandraß <niels@gandrass.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtext(
        'antivirus_optimizemedia/image_maxlongside_px',
        get_string('setting_image_maxlongside_px', 'antivirus_optimizemedia'),
        get_string('setting_image_maxlongside_px_desc', 'antivirus_optimizemedia'),
        '1320',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'antivirus_optimizemedia/image_quality',
        get_string('setting_image_quality', 'antivirus_optimizemedia'),
        get_string('setting_image_quality_desc', 'antivirus_optimizemedia'),
        '85',
        PARAM_INT
    ));
}
