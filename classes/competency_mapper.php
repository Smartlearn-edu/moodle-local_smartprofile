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
 * Core Competency Mastery Passport Mapper (Community Free Edition).
 *
 * Queries Moodle's native `core_competency` tables in bulk (zero N+1 queries)
 * to render a clean Competency Mastery Summary grouped by Competency Framework.
 *
 * @package     local_smartprofile
 * @copyright   2026 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competency_mapper {
    /**
     * Retrieves structured competency mastery summary grouped by framework.
     *
     * @param int $userid
     * @return array|null Returns null when competencies are disabled or user has none
     */
    public static function get_user_competencies(int $userid): ?array {
        global $CFG, $DB;

        if (empty($CFG->enablecompetencies) || $userid <= 0) {
            return null;
        }

        $dbman = $DB->get_manager();
        if (
            !$dbman->table_exists('competency_usercomp') ||
            !$dbman->table_exists('competency') ||
            !$dbman->table_exists('competency_framework')
        ) {
            return null;
        }

        $sql = "SELECT uc.id AS usercompid, uc.competencyid, uc.proficiency, uc.grade,
                       c.shortname AS compname, c.idnumber AS compidnumber, c.scaleid AS compscaleid,
                       cf.id AS frameworkid, cf.shortname AS frameworkname, cf.idnumber AS frameworkidnumber,
                       cf.scaleid AS fwscaleid
                  FROM {competency_usercomp} uc
                  JOIN {competency} c ON c.id = uc.competencyid
                  JOIN {competency_framework} cf ON cf.id = c.competencyframeworkid
                 WHERE uc.userid = :userid
              ORDER BY cf.shortname ASC, c.sortorder ASC, c.shortname ASC";
        $rows = $DB->get_records_sql($sql, ['userid' => $userid]);

        if (empty($rows)) {
            return null;
        }

        $scaleids = [];
        foreach ($rows as $r) {
            $sid = !empty($r->compscaleid) ? (int)$r->compscaleid : (int)$r->fwscaleid;
            if ($sid > 0) {
                $scaleids[$sid] = $sid;
            }
        }

        $scales = !empty($scaleids)
            ? $DB->get_records_list('scale', 'id', array_values($scaleids), '', 'id, scale')
            : [];

        $scaleitems = [];
        foreach ($scales as $sid => $srec) {
            $scaleitems[(int)$sid] = array_map('trim', explode(',', (string)$srec->scale));
        }

        $frameworks = [];
        $totalcomps = 0;
        $totalproficient = 0;

        foreach ($rows as $r) {
            $fid = (int)$r->frameworkid;
            if (!isset($frameworks[$fid])) {
                $frameworks[$fid] = [
                    'id'           => $fid,
                    'name'         => format_string($r->frameworkname),
                    'idnumber'     => s((string)$r->frameworkidnumber),
                    'total'        => 0,
                    'proficient'   => 0,
                    'mastery_pct'  => 0,
                    'competencies' => [],
                ];
            }

            $isproficient = !empty($r->proficiency);
            $totalcomps++;
            $frameworks[$fid]['total']++;
            if ($isproficient) {
                $totalproficient++;
                $frameworks[$fid]['proficient']++;
            }

            $sid = !empty($r->compscaleid) ? (int)$r->compscaleid : (int)$r->fwscaleid;
            $gradelabel = '';
            if (!empty($r->grade) && $sid > 0 && isset($scaleitems[$sid])) {
                $idx = (int)$r->grade - 1;
                if (isset($scaleitems[$sid][$idx])) {
                    $gradelabel = format_string($scaleitems[$sid][$idx]);
                }
            }

            $frameworks[$fid]['competencies'][] = [
                'id'              => (int)$r->competencyid,
                'name'            => format_string($r->compname),
                'idnumber'        => s((string)$r->compidnumber),
                'is_proficient'   => $isproficient,
                'grade_label'     => $gradelabel,
                'has_grade_label' => ($gradelabel !== ''),
            ];
        }

        foreach ($frameworks as &$fw) {
            $fw['mastery_pct'] = ($fw['total'] > 0) ? (int)round(($fw['proficient'] / $fw['total']) * 100) : 0;
        }
        unset($fw);

        return [
            'total_competencies'  => $totalcomps,
            'proficient_count'    => $totalproficient,
            'inprogress_count'    => max(0, $totalcomps - $totalproficient),
            'overall_mastery_pct' => ($totalcomps > 0) ? (int)round(($totalproficient / $totalcomps) * 100) : 0,
            'frameworks'          => array_values($frameworks),
        ];
    }
}
