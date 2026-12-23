<?php

declare(strict_types=1);

return [
    // Single global cutover decided by the business: Odoo transaction listing
    // starts 1 Nov 2026; DMS FoxPro archive covers visits through 31 Oct 2026.
    'cutover_date' => env('PRE_ODOO_CUTOVER_DATE', '2026-11-01'),
    'archive_end_date' => env('PRE_ODOO_ARCHIVE_END_DATE', '2026-10-31'),
    'viewer_badge' => 'Pre-Odoo Archive — Data as of 31 Oct 2026',

    // When true, all archive imports and destructive database actions are
    // blocked server-side. Active Reference Catalog (labour codes, custom
    // labour codes, and part supersessions) remains writable.
    'frozen' => (bool) env('ARCHIVE_FROZEN', true),
];
