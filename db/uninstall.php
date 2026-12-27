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

/**
 * What the AI Usage Guard plugin does before it is uninstalled.
 *
 * @package   local_aiusageguard
 * @copyright 2026 Albedous Infosystem Pvt Ltd
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Turns on again the AI placements that the plugin had turned off, and puts back the AI choices of
 * activities before the table that keeps them is removed.
 *
 * @return bool
 */
function xmldb_local_aiusageguard_uninstall() {
    \local_aiusageguard\local\pause::restore(\local_aiusageguard\event\ai_resumed::REASON_UNINSTALL);
    \local_aiusageguard\local\choices::put_back_everything();
    return true;
}
