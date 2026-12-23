<?php
/**
 * Atomic counters shared by all requests, stored in rate_limits.
 *
 * Every budget is [limit, window in seconds]. Either all budgets are charged or
 * none is. Any storage problem refuses the reservation.
 */
function rate_budget_reserve(array $budgets, string $label): bool
{
    if (!$budgets || !rate_limit_table_exists()) {
        error_log($label . ' unavailable: rate_limits table is missing.');
        return false;
    }
    // All requests lock shared rows in the same order. The sentinel address
    // separates these counters from per-client-IP limiter rows.
    ksort($budgets);
    $db = get_db();
    if ($db->inTransaction()) {
        return false;
    }
    $now = date('Y-m-d H:i:s');
    try {
        $db->beginTransaction();
        $updates = [];
        foreach ($budgets as $key => [$limit, $window]) {
            db_query("INSERT IGNORE INTO rate_limits (rate_key, ip_address, attempts, window_start, updated_at) VALUES (?, '0.0.0.0', 0, ?, ?)", [$key, $now, $now]);
            $row = db_fetch_one("SELECT id, attempts, window_start FROM rate_limits WHERE rate_key = ? AND ip_address = '0.0.0.0' FOR UPDATE", [$key]);
            if (!$row) {
                throw new RuntimeException('Rate budget is unavailable.');
            }
            $start = strtotime($row['window_start']);
            $expired = $start === false || time() - $start >= $window;
            $attempts = $expired ? 0 : (int) $row['attempts'];
            if ($attempts >= $limit) {
                $db->rollBack();
                return false;
            }
            $updates[] = [$row['id'], $attempts + 1, $expired ? $now : $row['window_start']];
        }
        foreach ($updates as [$id, $attempts, $start]) {
            db_query('UPDATE rate_limits SET attempts = ?, window_start = ?, updated_at = ? WHERE id = ?', [$attempts, $start, $now, $id]);
        }
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log($label . ' unavailable: budget storage failed.');
        return false;
    }
}
