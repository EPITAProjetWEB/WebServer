<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storage Disk
    |--------------------------------------------------------------------------
    |
    | The filesystem disk where uploaded documents are written. Files are
    | never served directly from it: every read goes through the integrity
    | check of the matching stored_files row.
    |
    */

    'disk' => env('DOCUMENTS_DISK', 'documents'),

    /*
    |--------------------------------------------------------------------------
    | LibreOffice
    |--------------------------------------------------------------------------
    |
    | DOCX uploads are converted to PDF with LibreOffice running headless.
    | On macOS the binary usually lives at
    | /Applications/LibreOffice.app/Contents/MacOS/soffice.
    |
    */

    'libreoffice_binary' => env('LIBREOFFICE_BINARY', 'soffice'),

    'conversion_timeout' => (int) env('DOCUMENTS_CONVERSION_TIMEOUT', 60),

    /*
    |--------------------------------------------------------------------------
    | Upload Limits
    |--------------------------------------------------------------------------
    |
    | The maximum size of an uploaded document, in kilobytes.
    |
    */

    'max_upload_kb' => (int) env('DOCUMENTS_MAX_UPLOAD_KB', 10240),

];
