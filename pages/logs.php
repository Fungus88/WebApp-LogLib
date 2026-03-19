<?php
// pages/logs.php — Filterable log viewer with server-side DataTables.
// $conn is available from inc/db.php (included by index.php).

require_once __DIR__ . '/../inc/helpers.php';

// ── Filter dropdown options ───────────────────────────────────────────────────
$device_options = [];
$r = mysqli_query($conn, "SELECT DISTINCT device_host FROM netm_logs WHERE device_host IS NOT NULL ORDER BY device_host");
if ($r) { while ($row = mysqli_fetch_row($r)) { $device_options[] = $row[0]; } }

$event_options = [];
$r = mysqli_query($conn, "SELECT DISTINCT event_type FROM netm_logs WHERE event_type IS NOT NULL ORDER BY event_type");
if ($r) { while ($row = mysqli_fetch_row($r)) { $event_options[] = $row[0]; } }

// ── Active filter values (used to pre-fill form on page load) ─────────────────
$f_device = $_GET['device_host'] ?? '';
$f_event  = $_GET['event_type']  ?? '';
$f_from   = $_GET['date_from']   ?? '';
$f_to     = $_GET['date_to']     ?? '';

// ── JS BADGE_MAP generated from the PHP map — one source of truth ─────────────
$badge_map_json = json_encode(event_badge_map());
?>

<style>
/* Message column expand/collapse */
.msg-content {
    max-height: 60px;
    overflow: hidden;
    white-space: pre-wrap;
    word-break: break-word;
    transition: max-height .2s ease;
}
.msg-content.msg-expanded {
    max-height: 2000px; /* large enough for any realistic output */
}
.msg-toggle {
    font-size: .75rem;
    text-decoration: none;
    display: inline-block;
    margin-top: 2px;
    color: #0d6efd;
}
.msg-toggle:hover { text-decoration: underline; }
</style>

<!-- Filter bar — submission intercepted by JS, no page reload -->
<form id="filterForm" class="card border-0 shadow-sm mb-4" autocomplete="off">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-semibold small">Device Host</label>
                <select name="device_host" class="form-select form-select-sm">
                    <option value="">— All devices —</option>
                    <?php foreach ($device_options as $d): ?>
                        <option value="<?= htmlspecialchars($d) ?>"
                            <?= ($f_device === $d) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold small">Event Type</label>
                <select name="event_type" class="form-select form-select-sm">
                    <option value="">— All types —</option>
                    <?php foreach ($event_options as $e): ?>
                        <option value="<?= htmlspecialchars($e) ?>"
                            <?= ($f_event === $e) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($e) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold small">Date From</label>
                <input type="date" name="date_from" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($f_from) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold small">Date To</label>
                <input type="date" name="date_to" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($f_to) ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="fa-solid fa-filter me-1"></i>Filter
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnClearFilters"
                        title="Clear all filters">
                    <i class="fa-solid fa-xmark"></i>
                </button>
                <!-- CSV export: JS builds the URL from current form state and shows a loading state -->
                <button type="button" class="btn btn-success btn-sm" id="btnExport"
                        title="Export current filtered results to CSV">
                    <i class="fa-solid fa-file-csv me-1"></i>CSV
                </button>
            </div>
        </div>
    </div>
</form>

<!-- Results table -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex align-items-center py-3 gap-2">
        <span class="fw-semibold">
            <i class="fa-solid fa-list-ul me-2 text-primary"></i>Log Entries
        </span>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <button type="button" class="btn btn-sm btn-outline-danger d-none" id="btnDeleteSelected">
                <i class="fa-solid fa-trash me-1"></i>
                <span id="deleteLabel">Delete</span>
            </button>
            <span class="badge bg-secondary" id="rowCountBadge">Loading…</span>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table id="logsTable" class="table table-striped table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:2.2rem; text-align:center;">
                            <!-- Selects all rows visible on the current page only -->
                            <input type="checkbox" id="checkAll" class="form-check-input"
                                   title="Select / deselect all rows on this page">
                        </th>
                        <th>ID</th>
                        <th>Logged At</th>
                        <th>Device Host</th>
                        <th>Event Type</th>
                        <th>Command</th>
                        <th>Message</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // ── Badge colour map — generated from PHP so it never drifts from helpers.php
    var BADGE_MAP = <?= $badge_map_json ?>;

    function escHtml(s) {
        return String(s || '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ── DataTables ────────────────────────────────────────────────────────────
    // ajax.data reads directly from the form elements at call time, so filter
    // changes only require calling table.ajax.reload() — no JS variable to sync.
    var table = $('#logsTable').DataTable({
        serverSide:  true,
        processing:  true,
        ajax: {
            url:  'logs_data.php',
            type: 'GET',
            data: function (d) {
                return $.extend({}, d, {
                    device_host: $('[name="device_host"]').val(),
                    event_type:  $('[name="event_type"]').val(),
                    date_from:   $('[name="date_from"]').val(),
                    date_to:     $('[name="date_to"]').val(),
                });
            },
        },
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100, 250],
        order: [[2, 'desc']],
        columns: [
            // 0 — checkbox
            {
                data: null, orderable: false, searchable: false, className: 'text-center',
                render: function (data, type, row) {
                    return '<input type="checkbox" class="form-check-input row-check" value="'
                           + escHtml(row.id) + '">';
                },
            },
            // 1 — id
            { data: 'id', className: 'text-muted small' },
            // 2 — logged_at
            { data: 'logged_at', className: 'text-nowrap small' },
            // 3 — device_host
            { data: 'device_host', className: 'text-nowrap small' },
            // 4 — event_type badge
            {
                data: 'event_type',
                render: function (data) {
                    if (!data) return '';
                    var colour = BADGE_MAP[data.toUpperCase()] || 'dark';
                    return '<span class="badge bg-' + colour + '">' + escHtml(data) + '</span>';
                },
            },
            // 5 — command
            {
                data: 'command', className: 'small text-nowrap',
                render: function (data) {
                    return data ? '<code>' + escHtml(data) + '</code>' : '';
                },
            },
            // 6 — message: cap height at 60px, show expand toggle for long entries.
            // 300 chars is a reasonable threshold — short INFO/COMMAND messages
            // render inline; large OUTPUT entries (e.g. show running-config)
            // are collapsed so they don't dominate the table.
            {
                data: 'message', orderable: false,
                render: function (data) {
                    if (!data) return '';
                    var escaped = escHtml(data);
                    if (data.length <= 300) {
                        return '<span style="white-space:pre-wrap;word-break:break-word;">' + escaped + '</span>';
                    }
                    return '<div class="msg-wrapper">'
                         + '<div class="msg-content">' + escaped + '</div>'
                         + '<a href="#" class="msg-toggle">\u25bc Show more</a>'
                         + '</div>';
                },
                createdCell: function (td) { td.style.maxWidth = '420px'; },
            },
        ],
        drawCallback: function () {
            var info = this.api().page.info();
            $('#rowCountBadge').text(
                info.recordsDisplay.toLocaleString() + ' row' +
                (info.recordsDisplay !== 1 ? 's' : '')
            );
            // Re-apply checked state from selectedIds (persists across page turns)
            $('#logsTable tbody .row-check').each(function () {
                this.checked = selectedIds.has(this.value);
            });
            syncCheckAll();
            updateDeleteBtn();
        },
        // Relabel the DataTables search box so users understand it searches
        // message/command text — distinct from the structured filter form above.
        language: { search: 'Search message / command:' },
    });

    // ── Filter form — JS-driven, no page reload ───────────────────────────────
    $('#filterForm').on('submit', function (e) {
        e.preventDefault();
        pushFilterState();
        table.ajax.reload();
    });

    $('#btnClearFilters').on('click', function () {
        $('[name="device_host"]').val('');
        $('[name="event_type"]').val('');
        $('[name="date_from"]').val('');
        $('[name="date_to"]').val('');
        history.pushState({}, '', '?page=logs');
        table.ajax.reload();
    });

    // Keep the URL in sync with filter state so bookmarks and back-button work
    function pushFilterState() {
        var params = new URLSearchParams();
        params.set('page', 'logs');
        var device = $('[name="device_host"]').val();
        var event  = $('[name="event_type"]').val();
        var from   = $('[name="date_from"]').val();
        var to     = $('[name="date_to"]').val();
        if (device) params.set('device_host', device);
        if (event)  params.set('event_type',  event);
        if (from)   params.set('date_from',   from);
        if (to)     params.set('date_to',     to);
        history.pushState({}, '', '?' + params.toString());
    }

    // ── CSV export — builds URL from current form state, shows loading state ──
    $('#btnExport').on('click', function () {
        var params = new URLSearchParams();
        params.set('page', 'export_csv');
        var device = $('[name="device_host"]').val();
        var event  = $('[name="event_type"]').val();
        var from   = $('[name="date_from"]').val();
        var to     = $('[name="date_to"]').val();
        if (device) params.set('device_host', device);
        if (event)  params.set('event_type',  event);
        if (from)   params.set('date_from',   from);
        if (to)     params.set('date_to',     to);

        var $btn = $(this);
        $btn.html('<span class="spinner-border spinner-border-sm me-1"></span>Preparing…')
            .prop('disabled', true);
        window.location.href = 'index.php?' + params.toString();
        // Restore button after 3s — enough time for the download to start
        setTimeout(function () {
            $btn.html('<i class="fa-solid fa-file-csv me-1"></i>CSV').prop('disabled', false);
        }, 3000);
    });

    // ── Message expand / collapse ─────────────────────────────────────────────
    $('#logsTable tbody').on('click', '.msg-toggle', function (e) {
        e.preventDefault();
        var $content  = $(this).prev('.msg-content');
        var expanded  = $content.hasClass('msg-expanded');
        $content.toggleClass('msg-expanded');
        $(this).text(expanded ? '\u25bc Show more' : '\u25b2 Show less');
    });

    // ── Row selection — persists across page turns ────────────────────────────
    var selectedIds = new Set();

    $('#logsTable tbody').on('change', '.row-check', function () {
        if (this.checked) { selectedIds.add(this.value); }
        else              { selectedIds.delete(this.value); }
        syncCheckAll();
        updateDeleteBtn();
    });

    // checkAll only operates on the current page — label says so explicitly
    $('#checkAll').on('change', function () {
        var checked = this.checked;
        $('#logsTable tbody .row-check').each(function () {
            this.checked = checked;
            if (checked) { selectedIds.add(this.value); }
            else         { selectedIds.delete(this.value); }
        });
        updateDeleteBtn();
    });

    function syncCheckAll() {
        var $boxes   = $('#logsTable tbody .row-check');
        var total    = $boxes.length;
        var nChecked = $boxes.filter(':checked').length;
        var el       = document.getElementById('checkAll');
        el.checked       = total > 0 && nChecked === total;
        el.indeterminate = nChecked > 0 && nChecked < total;
    }

    function updateDeleteBtn() {
        var count = selectedIds.size;
        if (count > 0) {
            $('#btnDeleteSelected').removeClass('d-none');
            // Explicitly state the count refers to all selected rows across pages,
            // not just the current page, so the number is never misleading
            $('#deleteLabel').text(
                'Delete ' + count + ' selected' + (count > 1 ? ' rows' : ' row')
            );
        } else {
            $('#btnDeleteSelected').addClass('d-none');
        }
    }

    // ── Bulk delete ───────────────────────────────────────────────────────────
    $('#btnDeleteSelected').on('click', function () {
        var ids = Array.from(selectedIds);
        if (!ids.length) return;

        var noun = ids.length === 1 ? '1 log entry' : ids.length + ' log entries';
        if (!confirm('Permanently delete ' + noun + '?\n\nThis cannot be undone.')) return;

        var fd = new FormData();
        ids.forEach(function (id) { fd.append('ids[]', id); });

        fetch('logs_delete.php', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json.ok) {
                    selectedIds.clear();
                    document.getElementById('checkAll').checked       = false;
                    document.getElementById('checkAll').indeterminate = false;
                    updateDeleteBtn();
                    table.ajax.reload(null, false);
                } else {
                    alert('Delete failed: ' + (json.msg || 'unknown error'));
                }
            })
            .catch(function (err) {
                alert('Request failed: ' + err.message);
            });
    });
})();
</script>
