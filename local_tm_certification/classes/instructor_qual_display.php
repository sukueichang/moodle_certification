<?php
/**
 * Display model for instructor qualification and certificate gallery.
 * Reads existing catalog_manager / video matrix only. Does not decide eligibility.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/catalog_manager.php');
require_once(__DIR__ . '/session_manager.php');
require_once(__DIR__ . '/instructor_video_manager.php');

class instructor_qual_display {

    /**
     * YYYY/MM/DD in the current user timezone.
     *
     * @param int $timestamp
     * @return string
     */
    public static function format_ymd(int $timestamp): string {
        if ($timestamp <= 0) {
            return '';
        }
        $dt = new \DateTime('@' . $timestamp);
        $dt->setTimezone(\core_date::get_user_timezone_object());
        return $dt->format('Y/m/d');
    }

    /**
     * Snapshot for the instructor qualification page and certificate gallery.
     *
     * @param int $userid
     * @return array
     */
    public static function snapshot(int $userid): array {
        $levels = session_manager::level_options();
        $held = catalog_manager::get_user_instructor_levels($userid);
        $unified = catalog_manager::get_instructor_unified_status($userid);
        $highest = (string)($unified['level'] ?? '');
        $status = (string)($unified['status'] ?? catalog_manager::INSTR_STATUS_PENDING);
        $months = (int)($unified['months'] ?? 0);
        $expiresat = !empty($unified['expiresat']) ? (int)$unified['expiresat'] : 0;
        $anchor = !empty($unified['anchor']) ? (int)$unified['anchor'] : 0;
        $extendon = catalog_manager::instructor_extend_by_teaching();
        $teachsessions = [];
        if ($highest !== '' && $expiresat > 0 && $anchor > 0) {
            $teachsessions = catalog_manager::instructor_qualifying_teaching_sessions($userid, (object)[
                'periodstart' => $unified['anchor'],
                'expiresat' => $unified['expiresat'],
            ]);
        }
        $teachcount = count($teachsessions);
        $teachneed = 1;
        $eligible = $extendon && $expiresat > 0 && $teachcount >= $teachneed;
        $extendedto = ($expiresat > 0 && $months > 0)
            ? catalog_manager::instructor_expiry_timestamp($expiresat, $months)
            : 0;
        $matrix = instructor_video_manager::upload_matrix($userid);
        $renewvideo = false;
        foreach ($matrix as $rule) {
            if (!empty($rule['open']) && (($rule['purpose'] ?? '') === instructor_video_manager::PURPOSE_RENEW)) {
                $renewvideo = true;
                break;
            }
        }
        $canrecertclass = ($highest === 'basic' || $highest === 'intermediate');
        $highestlabel = $highest !== '' ? ($levels[$highest] ?? $highest) : '';

        $banner = self::banner_state(
            $held,
            $status,
            $expiresat,
            $extendon,
            $eligible,
            $highestlabel,
            $canrecertclass,
            $renewvideo
        );

        return [
            'held' => $held,
            'highest' => $highest,
            'highestlabel' => $highestlabel,
            'status' => $status,
            'months' => $months,
            'expiresat' => $expiresat,
            'expireslabel' => self::format_ymd($expiresat),
            'anchor' => $anchor,
            'extendon' => $extendon,
            'eligible' => $eligible,
            'teachsessions' => $teachsessions,
            'teachcount' => $teachcount,
            'teachneed' => $teachneed,
            'extendedto' => $extendedto,
            'extendedtolabel' => self::format_ymd($extendedto),
            'renewvideo' => $renewvideo,
            'canrecertclass' => $canrecertclass,
            'banner' => $banner,
            'rules' => self::rule_cards($highest, $months, $extendon, $canrecertclass, $renewvideo, $status),
            'unified' => $unified,
            'levels' => $levels,
        ];
    }

    /**
     * Dynamic banner. Dates and level names come from the snapshot.
     *
     * @param array $held
     * @param string $status
     * @param int $expiresat
     * @param bool $extendon
     * @param bool $eligible
     * @param string $highestlabel
     * @param bool $canrecertclass
     * @param bool $renewvideo
     * @return array{key:string,tone:string,tag:string,title:string,body:string,showprogress:bool}
     */
    private static function banner_state(
        array $held,
        string $status,
        int $expiresat,
        bool $extendon,
        bool $eligible,
        string $highestlabel,
        bool $canrecertclass,
        bool $renewvideo
    ): array {
        if (empty($held)) {
            return [
                'key' => 'none',
                'tone' => 'muted',
                'tag' => get_string('instructor_qual_none_short', 'local_tm_certification'),
                'title' => get_string('instructor_qual_banner_none_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_banner_none_body', 'local_tm_certification'),
                'showprogress' => false,
            ];
        }
        if ($status === catalog_manager::INSTR_STATUS_PENDING || $expiresat <= 0) {
            return [
                'key' => 'pending',
                'tone' => 'warn',
                'tag' => get_string('cert_instr_status_pending', 'local_tm_certification'),
                'title' => get_string('instructor_qual_banner_pending_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_banner_pending_body', 'local_tm_certification'),
                'showprogress' => false,
            ];
        }
        if ($status === catalog_manager::INSTR_STATUS_EXPIRED) {
            $bodykey = 'instructor_qual_banner_expired_body';
            if ($renewvideo && !$canrecertclass) {
                $bodykey = 'instructor_qual_banner_expired_body_video';
            } else if (!$renewvideo && $canrecertclass) {
                $bodykey = 'instructor_qual_banner_expired_body_class';
            }
            return [
                'key' => 'expired',
                'tone' => 'expired',
                'tag' => get_string('instructor_qual_banner_expired_tag', 'local_tm_certification'),
                'title' => get_string('instructor_qual_banner_expired_title', 'local_tm_certification',
                    self::format_ymd($expiresat)),
                'body' => get_string($bodykey, 'local_tm_certification', $highestlabel),
                'showprogress' => false,
            ];
        }
        if (!$extendon) {
            return [
                'key' => 'extend_off',
                'tone' => 'muted',
                'tag' => get_string('instructor_qual_banner_off_tag', 'local_tm_certification'),
                'title' => get_string('instructor_qual_banner_off_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_banner_off_body', 'local_tm_certification'),
                'showprogress' => false,
            ];
        }
        if ($eligible) {
            return [
                'key' => 'met',
                'tone' => 'valid',
                'tag' => get_string('instructor_qual_banner_met_tag', 'local_tm_certification'),
                'title' => get_string('instructor_qual_banner_met_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_banner_met_body', 'local_tm_certification', (object)[
                    'expiry' => self::format_ymd($expiresat),
                    'extended' => self::format_ymd(catalog_manager::instructor_expiry_timestamp(
                        $expiresat,
                        catalog_manager::instructor_validity_months(
                            catalog_manager::highest_instructor_level($held)
                        )
                    )),
                ]),
                'showprogress' => true,
            ];
        }
        return [
            'key' => 'unmet',
            'tone' => 'warn',
            'tag' => get_string('instructor_qual_banner_unmet_tag', 'local_tm_certification'),
            'title' => get_string('instructor_qual_banner_unmet_title', 'local_tm_certification'),
            'body' => get_string('instructor_qual_banner_unmet_body', 'local_tm_certification', (object)[
                'expiry' => self::format_ymd($expiresat),
                'level' => $highestlabel,
            ]),
            'showprogress' => true,
        ];
    }

    /**
     * Rule cards that apply to this instructor.
     *
     * @param string $highest
     * @param int $months
     * @param bool $extendon
     * @param bool $canrecertclass
     * @param bool $renewvideo
     * @param string $status
     * @return array<int,array{icon:string,title:string,body:string}>
     */
    public static function rule_cards(
        string $highest,
        int $months,
        bool $extendon,
        bool $canrecertclass,
        bool $renewvideo,
        string $status
    ): array {
        $cards = [];
        $monthlabel = $months > 0 ? $months : catalog_manager::instructor_validity_months($highest !== '' ? $highest : 'basic');
        $cards[] = [
            'icon' => 'clock',
            'title' => get_string('instructor_qual_rule_validity_title', 'local_tm_certification'),
            'body' => get_string('instructor_qual_rule_validity_body', 'local_tm_certification', $monthlabel),
        ];
        if ($extendon) {
            $cards[] = [
                'icon' => 'refresh',
                'title' => get_string('instructor_qual_rule_extend_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_rule_extend_body', 'local_tm_certification', $monthlabel),
            ];
        } else {
            $cards[] = [
                'icon' => 'refresh',
                'title' => get_string('instructor_qual_rule_extend_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_rule_extend_off_body', 'local_tm_certification'),
            ];
        }
        if ($highest !== '' && ($renewvideo || $status === catalog_manager::INSTR_STATUS_EXPIRED || $status === catalog_manager::INSTR_STATUS_VALID)) {
            $cards[] = [
                'icon' => 'video',
                'title' => get_string('instructor_qual_rule_video_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_rule_video_body', 'local_tm_certification', $monthlabel),
            ];
        }
        if ($canrecertclass || $highest === '') {
            $cards[] = [
                'icon' => 'award',
                'title' => get_string('instructor_qual_rule_recert_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_rule_recert_body', 'local_tm_certification'),
            ];
        }
        if ($highest !== 'advanced') {
            $cards[] = [
                'icon' => 'up',
                'title' => get_string('instructor_qual_rule_promote_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_rule_promote_body', 'local_tm_certification'),
            ];
        }
        return $cards;
    }

    /**
     * Admin rule cards. Month counts come from current settings.
     *
     * @return array<int,array{icon:string,title:string,body:string}>
     */
    public static function admin_rule_cards(): array {
        $levels = session_manager::level_options();
        $bits = [];
        foreach ($levels as $lv => $label) {
            $bits[] = $label . ' ' . catalog_manager::instructor_validity_months($lv);
        }
        $extendon = catalog_manager::instructor_extend_by_teaching();
        $cards = [
            [
                'icon' => 'clock',
                'title' => get_string('instructor_qual_rule_validity_title', 'local_tm_certification'),
                'body' => get_string('admin_instr_rule_validity_body', 'local_tm_certification', implode(' / ', $bits)),
            ],
            [
                'icon' => 'refresh',
                'title' => get_string('instructor_qual_rule_extend_title', 'local_tm_certification'),
                'body' => $extendon
                    ? get_string('admin_instr_rule_extend_on_body', 'local_tm_certification')
                    : get_string('admin_instr_rule_extend_off_body', 'local_tm_certification'),
            ],
            [
                'icon' => 'video',
                'title' => get_string('instructor_qual_rule_video_title', 'local_tm_certification'),
                'body' => get_string('admin_instr_rule_video_body', 'local_tm_certification'),
            ],
            [
                'icon' => 'award',
                'title' => get_string('instructor_qual_rule_recert_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_rule_recert_body', 'local_tm_certification'),
            ],
            [
                'icon' => 'up',
                'title' => get_string('instructor_qual_rule_promote_title', 'local_tm_certification'),
                'body' => get_string('instructor_qual_rule_promote_body', 'local_tm_certification'),
            ],
        ];
        return $cards;
    }
}
