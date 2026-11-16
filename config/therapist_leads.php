<?php

/*
|--------------------------------------------------------------------------
| Therapist leads (Admin → People → Leads)
|--------------------------------------------------------------------------
|
| The lead file is an .xlsx workbook. The sheet named in import.sheet is read when present; otherwise
| the single sheet whose header row has lead columns is read (import.ignored_sheets are never
| considered). Every other sheet is ignored. The file is parsed twice: once for the preview and again, from the same
| server-side file, when the admin confirms the import.
|
*/

return [

    'import' => [

        'max_file_kb' => 5120, // largest upload accepted, in kilobytes

        'max_rows' => 2000, // data rows allowed in the sheet (header excluded); a larger file is refused

        'sheet' => 'New leads', // preferred sheet; if absent, the single sheet whose header row has lead columns is read

        'ignored_sheets' => ['Summary', 'Rejected by model'], // never read as a lead sheet (compared trimmed, case-insensitive)

        // Lowercase town or area name => region. Used when a row has a city but an empty region.
        'town_regions' => [

            'achrafieh' => 'Beirut',
            'badaro' => 'Beirut',
            'beirut' => 'Beirut',
            'corniche el mazraa' => 'Beirut',
            'hamra' => 'Beirut',
            'jnah' => 'Beirut',
            'mar elias' => 'Beirut',
            'mseitbeh' => 'Beirut',
            'ramlet el bayda' => 'Beirut',
            'rmeil' => 'Beirut',
            'sodeco' => 'Beirut',
            'talet el khiat' => 'Beirut',
            'tarik jdideh' => 'Beirut',
            'verdun' => 'Beirut',

            'aaramoun' => 'Mount Lebanon',
            'aajaltoun' => 'Mount Lebanon',
            'aamchit' => 'Mount Lebanon',
            'adonis' => 'Mount Lebanon',
            'airport highway' => 'Mount Lebanon',
            'antelias' => 'Mount Lebanon',
            'balloune' => 'Mount Lebanon',
            'barja' => 'Mount Lebanon',
            'bkhoshtay' => 'Mount Lebanon',
            'blat' => 'Mount Lebanon',
            'borj hammoud' => 'Mount Lebanon',
            'bshamoun' => 'Mount Lebanon',
            'chhim' => 'Mount Lebanon',
            'chiyah' => 'Mount Lebanon',
            'dalhoun' => 'Mount Lebanon',
            'deir el qamar' => 'Mount Lebanon',
            'dekouane' => 'Mount Lebanon',
            'furn el chebbak' => 'Mount Lebanon',
            'ghadir' => 'Mount Lebanon',
            'ghazir' => 'Mount Lebanon',
            'ghbaire' => 'Mount Lebanon',
            'hadath' => 'Mount Lebanon',
            'halat' => 'Mount Lebanon',
            'hammana' => 'Mount Lebanon',
            'haret hraik' => 'Mount Lebanon',
            'haret sakhr' => 'Mount Lebanon',
            'hazmieh' => 'Mount Lebanon',
            'hboub' => 'Mount Lebanon',
            'jall ed dib' => 'Mount Lebanon',
            'jbeil' => 'Mount Lebanon',
            'jdeidet el metn' => 'Mount Lebanon',
            'jisr el bacha' => 'Mount Lebanon',
            'jounieh' => 'Mount Lebanon',
            'kaslik' => 'Mount Lebanon',
            'ketermaya' => 'Mount Lebanon',
            'kfar hbabe' => 'Mount Lebanon',
            'mansouriye (el)' => 'Mount Lebanon',
            'mansouriye' => 'Mount Lebanon',
            'mazboud' => 'Mount Lebanon',
            'mazraa yachouaa' => 'Mount Lebanon',
            'mkalles' => 'Mount Lebanon',
            'mtayleb' => 'Mount Lebanon',
            'nabay' => 'Mount Lebanon',
            'nahr el mott' => 'Mount Lebanon',
            'qabr shmoun' => 'Mount Lebanon',
            'rabie (er)' => 'Mount Lebanon',
            'rabie' => 'Mount Lebanon',
            'raifoun' => 'Mount Lebanon',
            'safra (es)' => 'Mount Lebanon',
            'safra' => 'Mount Lebanon',
            'sin el fil' => 'Mount Lebanon',
            'zalka' => 'Mount Lebanon',
            'zouq mkayel' => 'Mount Lebanon',
            'zouq mosbeh' => 'Mount Lebanon',

            'amioun' => 'North',
            'anfeh' => 'North',
            'batroun' => 'North',
            'bcharre' => 'North',
            'chekka' => 'North',
            'dahr el ain' => 'North',
            'halba' => 'North',
            'kfar aaqqa' => 'North',
            'kfar hazir' => 'North',
            'kfar saroun' => 'North',
            'mina' => 'North',
            'qoubaiyat' => 'North',
            'tripoli' => 'North',
            'zgharta' => 'North',

            'baalbeck' => 'Bekaa',
            'baalbek' => 'Bekaa',
            'zahle' => 'Bekaa',
            'zahlé' => 'Bekaa',
            'jdita' => 'Bekaa',

            'aabbassiye' => 'South',
            'ghaziyeh (el)' => 'South',
            'ghaziyeh' => 'South',
            'qana' => 'South',
            'sour (tyr)' => 'South',
            'sour' => 'South',
            'tyr' => 'South',
            'qraiye' => 'South',

            'nabatieh' => 'Nabatieh',
            'kfar roummane' => 'Nabatieh',

        ],

        'cell_max_length' => 500, // longer cell text is cut to this many characters before validation

        'preview_list_limit' => 50, // rows listed per group in the import preview; the counts always cover every row

    ],

    'per_page_options' => [25, 50, 100], // rows per page the admin can pick

    'default_per_page' => 25, // rows per page when nothing is picked

    'notes_preview_length' => 80, // characters of notes shown in the table row

    'bulk_max_ids' => 1000, // most leads one bulk update, delete or export may touch

    'new_this_week_days' => 7, // a lead created within this many days counts as "New this week"

];
