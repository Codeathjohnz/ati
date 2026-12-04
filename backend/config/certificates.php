<?php

/*
| Certificate of Completion — the parts of the official ATI-RTC XIII template
| that change over time. Override in .env / Dokploy's Environment tab.
*/
return [
    'signatory_name' => env('CERT_SIGNATORY_NAME', 'NOEMI BETH G. MACARIO, CESE'),
    'signatory_title' => env('CERT_SIGNATORY_TITLE', 'OIC - Center Director'),

    // Optional: a transparent PNG of the signatory's signature, placed above
    // their name. Only add one the office has approved for e-certificates.
    'signature_path' => env('CERT_SIGNATURE_PATH', storage_path('app/certificate/signature.png')),

    'default_venue' => env('CERT_DEFAULT_VENUE', 'Agricultural Training Institute – Regional Training Center XIII, Los Angeles, Butuan City'),
];
