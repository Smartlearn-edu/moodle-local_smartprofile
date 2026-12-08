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
 * PHPUnit tests for Free competency_mapper.
 *
 * @package     local_smartprofile
 * @category    test
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_smartprofile\competency_mapper
 */
final class competency_mapper_test extends \advanced_testcase {
    /**
     * Verifies Free competency_mapper returns mastery summary when competencies are enabled.
     */
    public function test_get_user_competencies_summary(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();

        set_config('enablecompetencies', 0);
        $this->assertNull(competency_mapper::get_user_competencies($user->id));

        set_config('enablecompetencies', 1);
        $lpg = $this->getDataGenerator()->get_plugin_generator('core_competency');
        $fw = $lpg->create_framework(['shortname' => 'Free FW']);
        $comp = $lpg->create_competency(['competencyframeworkid' => $fw->get('id'), 'shortname' => 'Cloud Basics']);
        $lpg->create_user_competency([
            'userid' => $user->id,
            'competencyid' => $comp->get('id'),
            'proficiency' => 1,
        ]);

        $this->setAdminUser();
        $result = competency_mapper::get_user_competencies($user->id);
        $this->assertNotNull($result);
        $this->assertSame(1, $result['total_competencies']);
        $this->assertSame(1, $result['proficient_count']);
        $this->assertSame(100, $result['overall_mastery_pct']);
    }
}
