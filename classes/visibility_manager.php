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
 * Visibility manager for Smart Profile.
 *
 * Implements the 3-layer security and privacy model:
 * 1. Core Moodle Capability Gate (narrow, never widen)
 * 2. Staff Override Gate (local/smartprofile:viewallfields)
 * 3. User's Personal Toggle (User Preferences API)
 *
 * @package     local_smartprofile
 * @copyright   2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class visibility_manager {
    /** @var string User preference key */
    const PREFERENCE_KEY = 'local_smartprofile_visibility';

    /** @var string Visibility public */
    const VISIBILITY_PUBLIC = 'public';

    /** @var string Visibility private */
    const VISIBILITY_PRIVATE = 'private';

    /**
     * Returns the complete registry of toggleable profile fields.
     *
     * @return array
     */
    public static function get_field_registry(): array {
        return [
            'email' => [
                'category' => 'contact',
                'default'  => self::VISIBILITY_PRIVATE,
                'icon'     => 'fa-envelope',
                'title'    => 'field_email',
            ],
            'phone1' => [
                'category' => 'contact',
                'default'  => self::VISIBILITY_PRIVATE,
                'icon'     => 'fa-phone',
                'title'    => 'field_phone',
            ],
            'city' => [
                'category' => 'contact',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-location-dot',
                'title'    => 'field_city',
            ],
            'country' => [
                'category' => 'contact',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-globe',
                'title'    => 'field_country',
            ],
            'website' => [
                'category' => 'contact',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-globe',
                'title'    => 'website',
            ],
            'description' => [
                'category' => 'about',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-user',
                'title'    => 'field_description',
            ],
            'interests' => [
                'category' => 'about',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-tags',
                'title'    => 'field_interests',
            ],
            'courses' => [
                'category' => 'academic',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-book-open',
                'title'    => 'field_courses',
            ],
            'completedcourses' => [
                'category' => 'academic',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-graduation-cap',
                'title'    => 'field_completedcourses',
            ],
            'performance' => [
                'category' => 'academic',
                'default'  => self::VISIBILITY_PRIVATE,
                'icon'     => 'fa-chart-pie',
                'title'    => 'field_performance',
            ],
            'certificates' => [
                'category' => 'academic',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-certificate',
                'title'    => 'field_certificates',
            ],
            'competencies' => [
                'category' => 'academic',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-bullseye',
                'title'    => 'field_competencies',
            ],
            'badges' => [
                'category' => 'gamification',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-award',
                'title'    => 'field_badges',
            ],
            'skills' => [
                'category' => 'about',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-lightbulb',
                'title'    => 'field_skills',
            ],
            'social' => [
                'category' => 'contact',
                'default'  => self::VISIBILITY_PUBLIC,
                'icon'     => 'fa-share-nodes',
                'title'    => 'field_social',
            ],
            'activity' => [
                'category' => 'academic',
                'default'  => self::VISIBILITY_PRIVATE,
                'icon'     => 'fa-chart-line',
                'title'    => 'field_activity',
            ],
        ];
    }

    /**
     * Gets user visibility preferences merged with defaults.
     *
     * @param int $userid
     * @return array Key-value map of fieldname => 'public'|'private'
     */
    public static function get_user_preferences(int $userid): array {
        $registry = self::get_field_registry();
        $defaults = [];
        foreach ($registry as $field => $meta) {
            $defaults[$field] = $meta['default'];
        }

        $raw = get_user_preferences(self::PREFERENCE_KEY, null, $userid);
        if (empty($raw)) {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        return array_merge($defaults, $decoded);
    }

    /**
     * Sets user visibility preferences.
     *
     * @param int $userid
     * @param array $preferences
     * @return bool
     */
    public static function set_user_preferences(int $userid, array $preferences): bool {
        $registry = self::get_field_registry();
        $current = self::get_user_preferences($userid);

        foreach ($preferences as $key => $val) {
            if (isset($registry[$key])) {
                $current[$key] = ($val === self::VISIBILITY_PUBLIC) ? self::VISIBILITY_PUBLIC : self::VISIBILITY_PRIVATE;
            }
        }

        return set_user_preference(self::PREFERENCE_KEY, json_encode($current), $userid);
    }

    /**
     * Evaluates whether a field is visible to the viewer based on the 3-layer rule.
     *
     * Layer 1: Core capability gate (cannot be bypassed by user preference)
     * Layer 2: Staff override (local/smartprofile:viewallfields)
     * Layer 3: User personal preference (public vs private)
     *
     * @param string $fieldname
     * @param object $profileuser The user whose profile is being viewed
     * @param object $viewer The user viewing the profile
     * @param context_user|null $usercontext
     * @return bool
     */
    public static function is_field_visible(
        string $fieldname,
        object $profileuser,
        object $viewer,
        ?context_user $usercontext = null
    ): bool {
        global $CFG;

        // Profile owner always sees their own fields.
        if ($profileuser->id == $viewer->id) {
            return true;
        }

        // Required for enrol_sharing_course() in the email visibility rule.
        require_once($CFG->libdir . '/enrollib.php');

        if ($usercontext === null) {
            $usercontext = context_user::instance($profileuser->id, IGNORE_MISSING);
        }

        // ==========================================
        // LAYER 1: Core Moodle Capability Gate
        // ==========================================
        $systemcontext = context_system::instance();
        $canviewdetails = $usercontext && has_capability('moodle/user:viewdetails', $usercontext, $viewer);
        $isadmin = is_siteadmin($viewer);
        $canviewhiddendetails = $isadmin ||
            ($usercontext && has_capability('moodle/user:viewhiddendetails', $usercontext, $viewer)) ||
            has_capability('moodle/user:viewhiddendetails', $systemcontext, $viewer);

        // Enforce Moodle core $CFG->hiddenuserfields policy.
        if (!$canviewhiddendetails && !empty($CFG->hiddenuserfields)) {
            $hiddenfields = array_flip(explode(',', $CFG->hiddenuserfields));

            $fieldmap = [
                'description'      => 'description',
                'email'            => 'email',
                'city'             => 'city',
                'country'          => 'country',
                'timezone'         => 'timezone',
                'courses'          => 'mycourses',
                'completedcourses' => 'mycourses',
                'interests'        => 'interests',
                'skills'           => 'interests',
                'website'          => 'webpage',
                'social'           => 'webpage',
            ];

            $corefield = $fieldmap[$fieldname] ?? $fieldname;
            if (isset($hiddenfields[$corefield])) {
                return false;
            }
            if ($corefield === 'webpage' && isset($hiddenfields['url'])) {
                return false;
            }
        }

        switch ($fieldname) {
            case 'email':
                // Check maildisplay setting.
                if (!$isadmin && !has_capability('moodle/site:viewuseridentity', $systemcontext, $viewer)) {
                    if ($profileuser->maildisplay == 0) { // Hidden from everyone.
                        return false;
                    }
                    if ($profileuser->maildisplay == 2) { // Only members of the same course.
                        if (!enrol_sharing_course($profileuser, $viewer)) {
                            return false;
                        }
                    }
                }
                break;

            case 'phone1':
            case 'city':
            case 'country':
            case 'timezone':
            case 'website':
                // Respect site identity policy unless viewer has capability.
                if (!$isadmin && !$canviewdetails && !has_capability('moodle/site:viewuseridentity', $systemcontext, $viewer)) {
                    $identityfields = explode(',', $CFG->showuseridentity ?? '');
                    if (!in_array($fieldname, $identityfields) && !in_array('url', $identityfields)) {
                        return false;
                    }
                }
                break;

            case 'badges':
                if (empty($CFG->enablebadges)) {
                    return false;
                }
                // In core Moodle, viewing another user's badges requires moodle/badges:viewotherbadges.
                if (!$isadmin && (!$usercontext || !has_capability('moodle/badges:viewotherbadges', $usercontext, $viewer))) {
                    return false;
                }
                break;

            case 'description':
                if (
                    !empty($CFG->profilesforenrolledusersonly) &&
                    empty(enrol_get_users_courses($profileuser->id, true, 'id'))
                ) {
                    return false;
                }
                break;

            case 'activity':
                // Activity history is private by core nature unless teacher/admin.
                if (!$isadmin && !$canviewdetails) {
                    return false;
                }
                break;

            case 'performance':
                // Performance calculates course grade average and completion count.
                // Require grade-view capability or system administration before allowing visibility.
                $cangrade = $isadmin ||
                    has_capability('moodle/grade:viewall', $systemcontext, $viewer) ||
                    ($usercontext && has_capability('moodle/grade:viewall', $usercontext, $viewer));
                if (!$cangrade) {
                    return false;
                }
                break;

            case 'competencies':
                if (empty($CFG->enablecompetencies)) {
                    return false;
                }
                $cancomp = $isadmin ||
                    ($usercontext && has_capability('moodle/competency:usercompetencyview', $usercontext, $viewer)) ||
                    has_capability('moodle/competency:usercompetencyview', $systemcontext, $viewer);
                if (!$cancomp) {
                    return false;
                }
                break;
        }

        // ==========================================
        // LAYER 2: Staff Override Gate
        // ==========================================
        if (
            $isadmin || ($usercontext && has_capability('local/smartprofile:viewallfields', $usercontext, $viewer)) ||
            has_capability('local/smartprofile:viewallfields', $systemcontext, $viewer)
        ) {
            return true;
        }

        // ==========================================
        // LAYER 3: User Personal Toggle
        // ==========================================
        $userprefs = self::get_user_preferences($profileuser->id);
        $pref = $userprefs[$fieldname] ?? self::VISIBILITY_PUBLIC;

        return ($pref === self::VISIBILITY_PUBLIC);
    }

    /**
     * Determines whether the current user can view the profile of the target user.
     *
     * Supports Moodle 5.3+ (\core\user::can_view_profile) and earlier versions (user_can_view_profile).
     *
     * @param object $user The user object whose profile is being checked.
     * @param object|null $course Course object if checking in a course context.
     * @param context_user|null $usercontext User context.
     * @return bool True if permitted, false otherwise.
     */
    public static function can_view_profile(
        object $user,
        ?object $course = null,
        ?context_user $usercontext = null
    ): bool {
        if (method_exists(\core\user::class, 'can_view_profile')) {
            return \core\user::can_view_profile($user, $course, $usercontext);
        }
        return user_can_view_profile($user, $course, $usercontext);
    }
}
