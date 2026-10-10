<?php

namespace EGGL\PriceHistory\Modules\DigitalPriceList;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generates the CSV, archives it under its own timestamped name, then atomically republishes
 * current.csv as a copy of that archive entry. current.csv is only ever touched after the
 * archive write succeeds, so a failed run never removes the previously published file (spec §25/§32).
 */
class Generator
{
    const CRON_HOOK = 'eggl_ph_dpl_generate';
    const CONTINUE_HOOK = 'eggl_ph_dpl_generate_continue';
    const BATCH_SIZE = 200;
    const LOCK_OPTION = 'eggl_ph_dpl_generation_lock';
    const LOCK_TTL = 10 * MINUTE_IN_SECONDS;
    const RETENTION_DAYS = 30;
    const STATE_OPTION = 'eggl_ph_dpl_generation_state';
    const SEQUENCE_OPTION = 'eggl_ph_dpl_generation_sequence';
    // Keeps each HTTP/Action Scheduler request short regardless of catalog size (a full run chains
    // across as many ticks as needed via CONTINUE_HOOK; a large catalog processed in one request
    // reliably exceeds typical nginx/php-fpm timeouts, e.g. spec §7 "large catalog behavior").
    const TIME_BUDGET = 20;

    public function __construct()
    {
        add_action('admin_init', [self::class, 'maybe_schedule']);
        add_action(self::CRON_HOOK, [self::class, 'generate']);
        add_action(self::CONTINUE_HOOK, [self::class, 'generate']);
    }

    public static function maybe_schedule()
    {
        $settings = Helper::settings();
        if ($settings['enable'] && $settings['enable_schedule']) {
            self::reschedule($settings);
        }
    }

    /**
     * Avoids duplicate schedules on repeated activation/settings saves (spec §23), and re-schedules
     * when the configured time-of-day no longer matches what's actually scheduled (e.g. the user
     * changed Scheduled Generation Time) rather than leaving the old time in effect indefinitely.
     */
    public static function reschedule($settings)
    {
        if (!function_exists('as_unschedule_all_actions')) {
            return; // Action Scheduler unavailable; manual "Generate Now" still works.
        }
        if (empty($settings['enable']) || empty($settings['enable_schedule'])) {
            as_unschedule_all_actions(self::CRON_HOOK);
            return;
        }

        $next_run = function_exists('as_next_scheduled_action') ? as_next_scheduled_action(self::CRON_HOOK) : false;
        if ($next_run) {
            $scheduled_time = (new \DateTimeImmutable('@' . $next_run))->setTimezone(wp_timezone())->format('H:i');
            if ($scheduled_time === $settings['schedule_time']) {
                return; // Already scheduled at the desired time-of-day.
            }
            as_unschedule_all_actions(self::CRON_HOOK);
        }

        [$hour, $minute] = array_map('intval', explode(':', $settings['schedule_time']));
        $next = (new \DateTimeImmutable('today', wp_timezone()))->setTime($hour, $minute);
        if ($next->getTimestamp() <= time()) {
            $next = $next->modify('+1 day');
        }
        as_schedule_recurring_action($next->getTimestamp(), DAY_IN_SECONDS, self::CRON_HOOK, [], '', true);
    }

    /**
     * An exclusive lock via add_option()'s unique-key insert; self-recovers if a process crashed
     * mid-run. Returns a random token (identifying this specific run) on success, or false.
     */
    private static function lock()
    {
        $token = wp_generate_password(12, false);
        if (add_option(self::LOCK_OPTION, ['time' => time(), 'token' => $token], '', 'no')) {
            return $token;
        }
        $current = get_option(self::LOCK_OPTION, null);
        $locked_at = is_array($current) ? (int) ($current['time'] ?? 0) : 0;
        if ($locked_at && time() - $locked_at > self::LOCK_TTL) {
            delete_option(self::LOCK_OPTION);
            if (add_option(self::LOCK_OPTION, ['time' => time(), 'token' => $token], '', 'no')) {
                return $token;
            }
        }
        return false;
    }

    private static function unlock()
    {
        delete_option(self::LOCK_OPTION);
    }

    /**
     * Throws a RuntimeException carrying a static, hardcoded translated message. Never echoed
     * directly: callers only ever store it via Helper::set_status()/add_settings_error(), both of
     * which esc_html() it before output (see admin.php render_status() and settings_section()), so
     * routing every throw site through here lets one ignore comment cover all of them instead of
     * repeating the same justification at each call site.
     */
    private static function fail($message)
    {
        throw new \RuntimeException($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- see docblock above.
    }

    /** True only if the lock is both present and still owned by this run's token (not reclaimed by another run). */
    private static function own_lock($token)
    {
        $current = get_option(self::LOCK_OPTION, null);
        return is_array($current) && ($current['token'] ?? null) === $token;
    }

    /** Pushes the lock's staleness clock forward; a legitimately slow large-catalog run must not be reclaimed as crashed mid-way. */
    private static function renew_lock($token)
    {
        update_option(self::LOCK_OPTION, ['time' => time(), 'token' => $token], false);
    }

    private static function state()
    {
        $state = get_option(self::STATE_OPTION, null);
        return is_array($state) ? $state : null;
    }

    private static function save_state($state)
    {
        update_option(self::STATE_OPTION, $state, false);
    }

    private static function clear_state()
    {
        delete_option(self::STATE_OPTION);
    }

    /** Storage/generation sequence number, persisted and incremented once per logical run (never resets), matching the required "broj pohrane" file-name field. */
    private static function next_sequence()
    {
        $sequence = (int) get_option(self::SEQUENCE_OPTION, 0) + 1;
        update_option(self::SEQUENCE_OPTION, $sequence, false);
        return $sequence;
    }

    /** True while a generation run (this tick or a chained continuation) is in progress. */
    public static function is_running()
    {
        return self::state() !== null || (bool) get_option(self::LOCK_OPTION, false);
    }

    private static function ensure_dirs()
    {
        foreach ([Helper::upload_dir(), Helper::archive_dir()] as $dir) {
            if (!wp_mkdir_p($dir)) {
                self::fail(__('Could not create the price list storage directory.', 'garanlabs-eu-guarantee-notice-durability-labels'));
            }
            if (!file_exists($dir . '/index.php')) {
                file_put_contents($dir . '/index.php', "<?php\n// Silence is golden.\n");
            }
            if (!file_exists($dir . '/.htaccess')) {
                file_put_contents($dir . '/.htaccess', "Deny from all\n");
            }
        }
    }

    private static function write_row($handle, $row)
    {
        $row = array_map(static function ($value) {
            $value = wp_check_invalid_utf8((string) $value);
            // A leading apostrophe makes formula-looking text inert in spreadsheet applications.
            if (preg_match('/^[\s\x00-\x1f]*[=+@\-]/u', $value) || preg_match('/^[\t\r\n]/', $value)) {
                $value = "'" . $value;
            }
            return $value;
        }, $row);
        if (fputcsv($handle, $row, ',', '"', '') === false) {
            self::fail(__('Could not write CSV.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }
    }

    /** Published simple products and variations of published parents; shared with the REST endpoint. */
    public static function purchasable_join_where()
    {
        global $wpdb;
        return "LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent
            WHERE (
                (p.post_type = 'product' AND p.post_status = 'publish' AND EXISTS (
                    SELECT 1 FROM {$wpdb->term_relationships} tr
                    JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                    JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
                    WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_type' AND t.slug = 'simple'))
                OR (p.post_type = 'product_variation' AND p.post_status = 'publish' AND parent.post_type = 'product' AND parent.post_status = 'publish')
            )";
    }

    private static function product_ids($cursor, $max_id)
    {
        global $wpdb;
        // purchasable_join_where() (below) returns a fixed literal SQL fragment built only from
        // $wpdb table-name properties and hardcoded keywords, no external input; the sniffs below
        // can't see through that helper call, but every actual value here goes through the %d
        // placeholders that ARE passed to prepare().
        $sql = "SELECT p.ID FROM {$wpdb->posts} p " . self::purchasable_join_where() . ' AND p.ID > %d AND p.ID <= %d ORDER BY p.ID LIMIT %d';
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
        $ids = $wpdb->get_col($wpdb->prepare($sql, $cursor, $max_id, self::BATCH_SIZE));
        if ($wpdb->last_error) {
            self::fail(__('Could not read the product catalog.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }
        return array_map('intval', $ids);
    }

    /*
     * The methods below (through finish()) use raw fopen()/fwrite()/fclose()/rename() rather than
     * WP_Filesystem intentionally: writing a 50k+ row CSV needs true streaming (WP_Filesystem's
     * get_contents()/put_contents() load the whole file into memory), append-mode writes across
     * chained batches need byte-accurate fopen(..., 'ab'), and finish() depends on rename()'s
     * atomicity to guarantee current.csv is never left partially written (WP_Filesystem::move() on
     * non-direct transports falls back to copy+delete, which is not atomic and could serve a
     * truncated file mid-publish). See spec §7 "large catalog behavior" / "atomic publishing".
     */
    // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.rename_rename

    /** Deletes archive entries older than the retention window; never touches current.csv (outside this directory). */
    private static function cleanup_archive()
    {
        $cutoff = time() - self::RETENTION_DAYS * DAY_IN_SECONDS;
        foreach (glob(Helper::archive_dir() . '/*.csv') ?: [] as $file) {
            if (filemtime($file) < $cutoff) {
                wp_delete_file($file);
            }
        }
    }

    /**
     * Generated CSVs, each under its own name: the newest is the current list (kept even past the
     * retention window, so a stalled schedule never leaves the page empty); older ones are listed only
     * within cleanup_archive()'s cutoff, newest first.
     */
    public static function list_price_lists()
    {
        $entries = [];
        foreach (glob(Helper::archive_dir() . '/*.csv') ?: [] as $file) {
            $mtime = filemtime($file);
            if ($mtime !== false) {
                $entries[] = ['filename' => basename($file), 'timestamp' => $mtime];
            }
        }
        // Same-second runs tie on mtime; the name's timestamp/sequence then keeps the order stable.
        usort($entries, static fn($a, $b) => [$b['timestamp'], $b['filename']] <=> [$a['timestamp'], $a['filename']]);
        $current = array_shift($entries);
        $cutoff = time() - self::RETENTION_DAYS * DAY_IN_SECONDS;
        return [
            'current'  => $current,
            'previous' => array_values(array_filter($entries, static fn($entry) => $entry['timestamp'] >= $cutoff)),
        ];
    }

    /** Opens the tmp file and writes the header row once; returns the fresh progress state for process_batches(). */
    private static function start($token)
    {
        global $wpdb;
        self::ensure_dirs();
        $filename = Helper::build_filename(self::next_sequence());
        $archive_path = Helper::archive_dir() . '/' . $filename;
        $tmp_path = $archive_path . '.tmp';

        $handle = fopen($tmp_path, 'wb');
        if (!$handle) {
            self::fail(__('Could not create a temporary price list file.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }
        if (fwrite($handle, "\xEF\xBB\xBF") !== 3) {
            fclose($handle);
            self::fail(__('Could not write CSV.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }
        self::write_row($handle, apply_filters('eggl_ph_dpl_csv_columns', Product_Mapper::COLUMNS));
        fclose($handle);

        return [
            'tmp_path'     => $tmp_path,
            'archive_path' => $archive_path,
            'filename'     => $filename,
            'cursor'       => 0,
            'max_id'       => (int) $wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts}"),
            'count'        => 0,
            'token'        => $token,
        ];
    }

    /** Processes batches until the catalog is exhausted (returns true) or the tick's time budget runs out (returns false). */
    private static function process_batches(array &$state)
    {
        wc_set_time_limit(0);
        $deadline = microtime(true) + apply_filters('eggl_ph_dpl_time_budget', self::TIME_BUDGET);

        $handle = fopen($state['tmp_path'], 'ab');
        if (!$handle) {
            self::fail(__('Could not continue writing the price list file.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }
        try {
            while (true) {
                $ids = self::product_ids($state['cursor'], $state['max_id']);
                if (!$ids) {
                    return true;
                }
                $state['cursor'] = max($ids);
                _prime_post_caches($ids, false, true);
                foreach ($ids as $id) {
                    $product = wc_get_product($id);
                    if (!$product || !Product_Mapper::is_exportable($product)) {
                        continue;
                    }
                    self::write_row($handle, array_values(Product_Mapper::map($product)));
                    $state['count']++;
                }
                if (wp_cache_supports('flush_runtime')) {
                    wp_cache_flush_runtime();
                }
                if (microtime(true) >= $deadline) {
                    return false;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /** Archives the finished tmp file, then atomically republishes current.csv as a copy of it. */
    private static function finish($state)
    {
        if (!rename($state['tmp_path'], $state['archive_path'])) {
            wp_delete_file($state['tmp_path']);
            self::fail(__('Could not archive the generated price list.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }

        $current_tmp = Helper::upload_dir() . '/current.csv.tmp';
        if (!copy($state['archive_path'], $current_tmp) || !rename($current_tmp, Helper::upload_dir() . '/current.csv')) {
            wp_delete_file($current_tmp);
            // The just-archived file is still valid and retrievable; only the "current" pointer failed to update.
            self::fail(__('Price list archived, but could not publish current.csv.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }

        return ['rows' => $state['count'], 'filename' => $state['filename']];
    }
    // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.rename_rename

    /**
     * One bounded tick of a (possibly multi-tick) generation run. Starts a new run or resumes an
     * in-progress one; if the catalog isn't fully processed within this tick's time budget, saves
     * progress and chains itself via CONTINUE_HOOK rather than blocking the calling request further
     * (spec §7 "large catalog behavior" — a synchronous full-catalog run reliably 504s on a large
     * store over a real HTTP request, even though it completes fine in an unbounded CLI process).
     */
    public static function generate()
    {
        $settings = Helper::settings();
        if (empty($settings['enable'])) {
            return new \WP_Error('eggl_ph_dpl_disabled', __('Digital Price List is not enabled.', 'garanlabs-eu-guarantee-notice-durability-labels'));
        }

        $state = self::state();
        // A resumed state whose lock was reclaimed (e.g. a stuck continuation past LOCK_TTL, picked
        // up again later by a separate trigger such as the daily schedule) is orphaned: discard it
        // rather than risk two runs writing the same tmp file concurrently.
        if ($state !== null && !self::own_lock($state['token'] ?? null)) {
            wp_delete_file($state['tmp_path'] ?? '');
            self::clear_state();
            $state = null;
        }

        if ($state === null) {
            $token = self::lock();
            if (!$token) {
                $message = __('Another Digital Price List generation is already running.', 'garanlabs-eu-guarantee-notice-durability-labels');
                Helper::set_status(['error' => $message]);
                return new \WP_Error('eggl_ph_dpl_locked', $message);
            }
            try {
                $state = self::start($token);
            } catch (\Throwable $error) {
                Helper::set_status(['error' => $error->getMessage()]);
                self::unlock();
                return new \WP_Error('eggl_ph_dpl_failed', $error->getMessage());
            }
        } else {
            self::renew_lock($state['token']);
        }

        try {
            $done = self::process_batches($state);
        } catch (\Throwable $error) {
            wp_delete_file($state['tmp_path']);
            self::clear_state();
            self::unlock();
            Helper::set_status(['error' => $error->getMessage()]);
            return new \WP_Error('eggl_ph_dpl_failed', $error->getMessage());
        }

        if (!$done) {
            if (!function_exists('as_enqueue_async_action')) {
                // Action Scheduler is expected (bundled with the required WooCommerce dependency);
                // fall back to finishing synchronously rather than stalling forever with no chain.
                while (!$done) {
                    $done = self::process_batches($state);
                }
            } else {
                self::save_state($state);
                as_enqueue_async_action(self::CONTINUE_HOOK, [], '', false);
                return ['in_progress' => true, 'rows' => $state['count']];
            }
        }

        try {
            $result = self::finish($state);
        } catch (\Throwable $error) {
            self::clear_state();
            self::unlock();
            Helper::set_status(['error' => $error->getMessage()]);
            return new \WP_Error('eggl_ph_dpl_failed', $error->getMessage());
        }

        self::clear_state();
        self::unlock();
        Helper::set_status(['generated_at' => current_time('mysql'), 'rows' => $result['rows'], 'filename' => $result['filename'], 'error' => '']);
        self::cleanup_archive();
        do_action('eggl_ph_dpl_generated', $result);
        return $result;
    }
}
