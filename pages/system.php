<?php
// pages/system.php — Shell for the system status page.
// Renders a loading spinner; JS fetches the actual checks from system_check.php,
// caches the result in sessionStorage so re-clicking the tab is instant.
?>

<div id="systemShell">
    <!-- Loading state shown while checks are running -->
    <div id="systemLoading" class="text-center py-5">
        <div class="spinner-border text-primary mb-3" role="status" style="width:3rem;height:3rem;"></div>
        <p class="text-muted">Running checks — this may take a few seconds…</p>
    </div>

    <!-- Results injected here -->
    <div id="systemResults" class="d-none"></div>

    <!-- Footer with Re-run button — shown after first load -->
    <div id="systemFooter" class="d-none text-end mt-1">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnRerun">
            <i class="fa-solid fa-rotate-right me-1"></i>Re-run checks
        </button>
    </div>
</div>

<script>
(function () {
    'use strict';

    var CACHE_KEY = 'netm_system_check_html';
    var $loading  = document.getElementById('systemLoading');
    var $results  = document.getElementById('systemResults');
    var $footer   = document.getElementById('systemFooter');

    function showResults(html) {
        $loading.classList.add('d-none');
        $results.innerHTML = html;
        $results.classList.remove('d-none');
        $footer.classList.remove('d-none');
    }

    function showError(msg) {
        $loading.classList.add('d-none');
        $results.innerHTML =
            '<div class="alert alert-danger">' +
            '<i class="fa-solid fa-circle-xmark me-2"></i>' +
            '<strong>Failed to load checks:</strong> ' + msg +
            '</div>';
        $results.classList.remove('d-none');
        $footer.classList.remove('d-none');
    }

    function runChecks() {
        // Reset to loading state
        $results.classList.add('d-none');
        $footer.classList.add('d-none');
        $loading.classList.remove('d-none');

        fetch('system_check.php', { credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then(function (html) {
                try {
                    sessionStorage.setItem(CACHE_KEY, html);
                } catch (e) {
                    // sessionStorage full or unavailable — not critical
                }
                showResults(html);
            })
            .catch(function (err) {
                showError(err.message);
            });
    }

    // On load: use cached result if available, otherwise fetch fresh
    var cached = null;
    try { cached = sessionStorage.getItem(CACHE_KEY); } catch (e) {}

    if (cached) {
        showResults(cached);
    } else {
        runChecks();
    }

    // Re-run button: clear cache and fetch fresh
    document.getElementById('btnRerun').addEventListener('click', function () {
        try { sessionStorage.removeItem(CACHE_KEY); } catch (e) {}
        runChecks();
    });
})();
</script>