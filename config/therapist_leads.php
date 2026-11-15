<?php

/*
|--------------------------------------------------------------------------
| Therapist leads (Admin → People → Leads)
|--------------------------------------------------------------------------
|
| The weekly lead file is an .xlsx workbook. Only the sheet named in import.sheet is read; every
| other sheet is ignored. The file is parsed twice: once for the preview and again, from the same
| server-side file, when the admin confirms the import.
|
*/

return [

    'import' => [

        'max_file_kb' => 5120, // largest upload accepted, in kilobytes

        'max_rows' => 2000, // data rows allowed in the sheet (header excluded); a larger file is refused

        'sheet' => 'New leads', // the only sheet read from the workbook

        'cell_max_length' => 500, // longer cell text is cut to this many characters before validation

        'preview_list_limit' => 50, // rows listed per group in the import preview; the counts always cover every row

    ],

    'per_page_options' => [25, 50, 100], // rows per page the admin can pick

    'default_per_page' => 25, // rows per page when nothing is picked

    'notes_preview_length' => 80, // characters of notes shown in the table row

    'bulk_max_ids' => 1000, // most leads one bulk update, delete or export may touch

    'new_this_week_days' => 7, // a lead created within this many days counts as "New this week"

];
