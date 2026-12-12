<?php

namespace WPWand\Data\Migrations;

use WPWand\Automation\Schedules;

/**
 * Make every stored schedule say what its runs will actually do.
 *
 * Until 2.1.3 anyone who could write posts could save a schedule set to "Published", whatever
 * their role. Since 2.1.3 a run publishes only when the schedule's author may publish, or when an
 * editor set it to Published (`publish_by`); everything else is written as Pending review
 * (JobRunner::finalize_post). A schedule saved before that still reads "Published" on the screen
 * while its posts arrive as Pending. This sets those schedules to Pending so the screen and the
 * posts agree. Nothing that runs changes: those posts were already going to Pending.
 *
 * Only `post_status` is touched, and only on a schedule whose author cannot publish and that no
 * editor has approved. An author who can publish keeps "Published". Running it twice changes
 * nothing the second time.
 */
final class Migration_1_9_0_ScheduleStatusForAuthor implements MigrationInterface
{
    public function version(): string
    {
        return '1.9.0';
    }

    public function describe(): string
    {
        return 'Set schedules whose author cannot publish to Pending review, as their runs already are.';
    }

    public function up(): void
    {
        $all = get_option(Schedules::OPTION, []);
        if (!is_array($all) || !$all) {
            return;
        }

        $changed = false;
        foreach ($all as $i => $schedule) {
            if (!is_array($schedule) || ($schedule['post_status'] ?? '') !== 'publish') {
                continue;
            }

            // JobRunner::finalize_post writes as user 1 when a schedule has no author.
            $author = (int) ($schedule['author'] ?? 0);
            if ($author <= 0) {
                $author = 1;
            }
            if (user_can($author, 'publish_posts')) {
                continue;
            }

            $by = (int) ($schedule['publish_by'] ?? 0);
            if ($by > 0 && user_can($by, 'publish_posts') && user_can($by, 'edit_others_posts')) {
                continue;
            }

            $all[$i]['post_status'] = 'pending';
            $changed                = true;
        }

        if ($changed) {
            update_option(Schedules::OPTION, $all, false);
        }
    }
}
