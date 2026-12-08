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

namespace local_smartprofile;

/**
 * Event observer for cache invalidation.
 *
 * @package     local_smartprofile
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Invalidate cached profile metrics for the affected user.
     *
     * @param \core\event\base $event
     */
    public static function invalidate_profile_cache(\core\event\base $event): void {
        $userid = !empty($event->relateduserid) ? (int)$event->relateduserid : (int)$event->userid;
        if ($userid <= 0) {
            return;
        }
        $cache = \cache::make('local_smartprofile', 'profile_metrics');
        $cache->delete('metrics_' . $userid);
    }
}
