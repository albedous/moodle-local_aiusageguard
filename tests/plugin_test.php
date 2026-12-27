<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_aiusageguard;

#[\PHPUnit\Framework\Attributes\CoversClass(privacy\provider::class)]
/**
 * Proves that the plugin is installed.
 *
 * @covers    \local_aiusageguard\privacy\provider
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plugin_test extends \advanced_testcase {
    /**
     * The plugin is installed, at the version on disk, with its name and its privacy statement.
     */
    public function test_plugin_is_installed(): void {
        $info = \core_plugin_manager::instance()->get_plugin_info('local_aiusageguard');

        $this->assertNotNull($info);
        $this->assertNotEmpty($info->versiondb);
        $this->assertEquals($info->versiondisk, $info->versiondb);
        $this->assertSame('AI Usage Guard', get_string('pluginname', 'local_aiusageguard'));

        $this->assertSame('privacy:metadata', privacy\provider::get_reason());
        $this->assertTrue(get_string_manager()->string_exists(privacy\provider::get_reason(), 'local_aiusageguard'));
    }
}
