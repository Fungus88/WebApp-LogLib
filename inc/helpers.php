<?php
// inc/helpers.php — Shared utility functions used across pages and AJAX endpoints.

// ── Event badge colour map ────────────────────────────────────────────────────
// Single source of truth for both PHP (event_badge()) and JS (json_encoded
// into templates so the JS BADGE_MAP never drifts out of sync with PHP).

function event_badge_map(): array {
    return [
        'ERROR'   => 'danger',
        'WARNING' => 'warning',
        'WARN'    => 'warning',
        'INFO'    => 'info',
        'DEBUG'   => 'secondary',
        'SUCCESS' => 'success',
        'COMMAND' => 'primary',
        'CONFIG'  => 'warning',
        'OUTPUT'  => 'secondary',
    ];
}

/**
 * Returns the Bootstrap colour name for a log event type string.
 */
function event_badge(string $type): string {
    return event_badge_map()[strtoupper($type)] ?? 'dark';
}

// ── SQL WHERE builder ─────────────────────────────────────────────────────────

/**
 * Builds a parameterised WHERE clause from the four standard log filters.
 * Accepts any array with keys: device_host, event_type, date_from, date_to.
 *
 * Returns:
 *   'sql'    => "WHERE col = ? AND ..."  (empty string when no filters active)
 *   'values' => [...]
 *   'types'  => "sss..."
 */
function build_log_where(array $params): array {
    $parts  = [];
    $values = [];
    $types  = '';

    $device = trim($params['device_host'] ?? '');
    $event  = trim($params['event_type']  ?? '');
    $from   = trim($params['date_from']   ?? '');
    $to     = trim($params['date_to']     ?? '');

    if ($device !== '') {
        $parts[]  = 'device_host = ?';
        $values[] = $device;
        $types   .= 's';
    }
    if ($event !== '') {
        $parts[]  = 'event_type = ?';
        $values[] = $event;
        $types   .= 's';
    }
    if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $parts[]  = 'logged_at >= ?';
        $values[] = $from . ' 00:00:00';
        $types   .= 's';
    }
    if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $parts[]  = 'logged_at <= ?';
        $values[] = $to . ' 23:59:59';
        $types   .= 's';
    }

    return [
        'sql'    => $parts ? ('WHERE ' . implode(' AND ', $parts)) : '',
        'values' => $values,
        'types'  => $types,
    ];
}

// ── Prepared statement helpers ────────────────────────────────────────────────
// Use bind_result instead of get_result — works without mysqlnd (common on XAMPP).

/**
 * Execute a COUNT(*) prepared statement and return the integer result.
 * Pass empty $values / $types for queries with no parameters.
 * Returns false on prepare failure.
 */
function exec_prepared_count($conn, string $sql, string $types, array $values) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if (!empty($values)) {
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }
    mysqli_stmt_execute($stmt);
    $cnt = null;
    mysqli_stmt_bind_result($stmt, $cnt);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    return (int)$cnt;
}

/**
 * Execute a SELECT prepared statement and return all rows as associative arrays.
 * $col_names must exactly match the SELECT column list in order.
 * Pass empty $values / $types for queries with no parameters.
 * Returns false on prepare failure.
 */
function exec_prepared_select($conn, string $sql, string $types, array $values, array $col_names) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return false;
    if (!empty($values)) {
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }
    mysqli_stmt_execute($stmt);

    $row_data = array_fill(0, count($col_names), null);
    $refs     = [];
    foreach ($row_data as $i => &$val) {
        $refs[] = &$val;
    }
    mysqli_stmt_bind_result($stmt, ...$refs);

    $rows = [];
    while (mysqli_stmt_fetch($stmt)) {
        $row = [];
        foreach ($col_names as $i => $name) {
            $row[$name] = $row_data[$i];
        }
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}
