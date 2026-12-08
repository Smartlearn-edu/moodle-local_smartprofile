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

use context_system;
use context_user;

/**
 * Unit tests for Smart Profile 3-layer visibility_manager.
 *
 * @package     local_smartprofile
 * @category    test
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_smartprofile\visibility_manager
 */
final class visibility_manager_test extends \advanced_testcase {
    /**
     * Tests that the 3-layer visibility model enforces core gates, staff overrides, and user toggles.
     */
    public function test_three_layer_visibility(): void {
        global $DB;
        $this->resetAfterTest();

        $student = $this->getDataGenerator()->create_user(['city' => 'Amman', 'country' => 'JO']);
        $peer = $this->getDataGenerator()->create_user();
        $manager = $this->getDataGenerator()->create_user();

        $managerrole = $DB->get_record('role', ['shortname' => 'manager'], '*', MUST_EXIST);
        role_assign($managerrole->id, $manager->id, context_system::instance()->id);

        $userctx = context_user::instance($student->id);

        // Owner always sees own fields.
        $this->assertTrue(visibility_manager::is_field_visible('email', $student, $student, $userctx));

        // Peer cannot see performance without grade:viewall.
        $this->assertFalse(visibility_manager::is_field_visible('performance', $student, $peer, $userctx));

        // User toggles description to private -> peer cannot see, manager with viewallfields can see.
        visibility_manager::set_user_preferences($student->id, ['description' => visibility_manager::VISIBILITY_PRIVATE]);
        $this->assertFalse(visibility_manager::is_field_visible('description', $student, $peer, $userctx));
        $this->assertTrue(visibility_manager::is_field_visible('description', $student, $manager, $userctx));

        // Layer 1 core hiddenuserfields blocks peer even if user sets description public.
        visibility_manager::set_user_preferences($student->id, ['description' => visibility_manager::VISIBILITY_PUBLIC]);
        set_config('hiddenuserfields', 'description');
        $this->assertFalse(visibility_manager::is_field_visible('description', $student, $peer, $userctx));
    }
}
