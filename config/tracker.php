<?php

/*
|--------------------------------------------------------------------------
| Action Plan Tracker settings
|--------------------------------------------------------------------------
|
| These were the CONFIG constants at the top of the original single-file
| prototype (data.js). The values are shared with the browser through the
| page layout, so the PHP and JavaScript sides always agree.
|
*/

return [

    // Shown on the sign-in cover, the side menu and every printed report.
    'office' => env('TRACKER_OFFICE', 'DTI Bohol Provincial Office'),

    // The prototype pretends today is this date so the sample 2027 plan has
    // data to show. Leave it empty (TRACKER_DEMO_TODAY=) to use the real date.
    'demo_today' => env('TRACKER_DEMO_TODAY', '2027-05-12'),

    // Dates and times are shown and worked out in this time zone.
    'timezone' => env('TRACKER_TIMEZONE', 'Asia/Manila'),

    // A month's accomplishments are due on this day of the following month.
    'report_due_day' => 5,

    // Demo mode shows the demo accounts on the sign-in page and the
    // "Reset demo data" button in the top bar.
    'demo_mode' => (bool) env('TRACKER_DEMO_MODE', false),

    // Password for every demo account created by the seeder.
    'demo_password' => 'demo1234',

    // Where proof files are kept (a disk in config/filesystems.php): "local" is this computer,
    // "supabase" is Supabase Storage.
    'proof_disk' => env('TRACKER_PROOF_DISK', 'local'),

    // Proof files: largest upload in megabytes and longest description.
    // Vercel refuses anything over 4.5 MB, so it's 4 there (set in Dockerfile.vercel).
    // If PHP allows less (upload_max_filesize in php.ini), the tracker uses and shows that limit.
    'max_file_mb' => (int) env('TRACKER_MAX_FILE_MB', 10),
    'max_file_description' => 200,

    // Division codes from the Excel template.
    'divisions' => ['SDD', 'CPD', 'FAD', 'PMSU', 'HR'],

    'categories' => ['PGS', 'OORC', 'PGS & OORC'],

    'indicator_types' => ['count', 'amount', 'stock', 'percent', 'level'],

    // Assigned areas in the Add user form: the provincial office (BPO), NC BOSS,
    // NC BPO, then a Negosyo Center (NC) for every town in Bohol. Add, rename or
    // remove lines here. Admins can also type a new area in the form, and it
    // stays in the list for the next account.
    'assigned_areas' => [
        'BPO',
        'NC BOSS',
        'NC BPO',
        'NC Alburquerque',
        'NC Alicia',
        'NC Anda',
        'NC Antequera',
        'NC Baclayon',
        'NC Balilihan',
        'NC Batuan',
        'NC Bien Unido',
        'NC Bilar',
        'NC Buenavista',
        'NC Calape',
        'NC Candijay',
        'NC Carmen',
        'NC Catigbian',
        'NC Clarin',
        'NC Corella',
        'NC Cortes',
        'NC Dagohoy',
        'NC Danao',
        'NC Dauis',
        'NC Dimiao',
        'NC Duero',
        'NC Garcia Hernandez',
        'NC Getafe',
        'NC Guindulman',
        'NC Inabanga',
        'NC Jagna',
        'NC Lila',
        'NC Loay',
        'NC Loboc',
        'NC Loon',
        'NC Mabini',
        'NC Maribojoc',
        'NC Panglao',
        'NC Pilar',
        'NC Pres. Carlos P. Garcia',
        'NC Sagbayan',
        'NC San Isidro',
        'NC San Miguel',
        'NC Sevilla',
        'NC Sierra Bullones',
        'NC Sikatuna',
        'NC Tagbilaran',
        'NC Talibon',
        'NC Trinidad',
        'NC Tubigon',
        'NC Ubay',
        'NC Valencia',
    ],

    // Fund sources in the activity form. Staff can also type another one
    // there, and it stays in the list.
    'budget_sources' => ['DTI-NC', 'DTI Regular Fund', 'LGU', 'Partner agency'],

    // The types of expense a budget can be allocated to: UACS object code =>
    // name (10 digits: the 8-digit account and its 2-digit sub-code). Codes are
    // from the Government Accounting Manual for National Government Agencies,
    // Volume III. Add, rename or reorder lines here and the activity form follows.
    'expense_types' => [
        '5020102000' => 'Traveling Expenses - Foreign',
        '5020101000' => 'Traveling Expenses - Local',
        '5020301000' => 'Office Supplies Expenses',
        '5020302000' => 'Accountable Forms Expenses',
        '5020307000' => 'Drugs and Medicine Expenses',
        '5020201000' => 'Training Expenses',
        '5020202000' => 'Scholarship Grants/Expenses',
        '5020303000' => 'Non-Accountable Forms Expenses',
        '5020305000' => 'Food Supplies Expenses',
        '5020308000' => 'Medical, Dental and Laboratory Supplies Expenses',
        '5020309000' => 'Fuel, Oil and Lubricants Expenses',
        '5020311001' => 'Textbooks and Instructional Materials Expenses',
        '5020321002' => 'Semi-Expendable Office Equipment',
        '5020321003' => 'Semi-Expendable ICT Equipment',
        '5020322001' => 'Semi-Expendable Furniture and Fixtures',
        '5020322002' => 'Semi-Expendable Books',
        '5020399000' => 'Other Supplies and Materials Expenses',
        '5020401000' => 'Water Expenses',
        '5020402000' => 'Electricity Expenses',
        '5020501000' => 'Postage and Courier Expenses',
        '5020502001' => 'Telephone Expenses - Mobile',
        '5020502002' => 'Telephone Expenses - Landline',
        '5020503000' => 'Internet Subscription Expenses',
        '5020504000' => 'Cable, Satellite, Telegraph and Radio Expenses',
        '5020601001' => 'Awards/Rewards Expenses',
        '5020602000' => 'Prizes',
        '5020701000' => 'Survey Expenses',
        '5020702000' => 'Research, Exploration and Development Expenses',
        '5021003000' => 'Extraordinary and Miscellaneous Expenses',
        '5021101000' => 'Legal Services',
        '5021102000' => 'Auditing Services',
        '5021103000' => 'Consultancy Services',
        '5021199000' => 'Other Professional Services',
        '5021201000' => 'Environment/Sanitary Services',
        '5021202000' => 'Janitorial Services',
        '5021203000' => 'Security Services',
        '5021299000' => 'Other General Services',
        '5021304001' => 'Repairs and Maintenance - Buildings',
        '5021305002' => 'Repairs and Maintenance - Office Equipment',
        '5021305003' => 'Repairs and Maintenance - ICT Equipment',
        '5021306001' => 'Repairs and Maintenance - Motor Vehicles',
        '5021307000' => 'Repairs and Maintenance - Furniture and Fixtures',
        '5021501001' => 'Taxes, Duties and Licenses',
        '5021502000' => 'Fidelity Bond Premiums',
        '5021503000' => 'Insurance Expenses',
        '5021601000' => 'Labor and Wages',
        '5029901000' => 'Advertising Expenses',
        '5029902000' => 'Printing and Publication Expenses',
        '5029903000' => 'Representation Expenses',
        '5029904000' => 'Transportation and Delivery Expenses',
        '5029905001' => 'Rent - Buildings and Structures',
        '5029905003' => 'Rent - Motor Vehicles',
        '5029905004' => 'Rent - Equipment',
        '5029906000' => 'Membership Dues and Contributions to Organizations',
        '5029907000' => 'Subscription Expenses',
        '5029908000' => 'Donations',
        '5029999000' => 'Other Maintenance and Operating Expenses',
    ],

    // The menu for each role: route name => [label, icon]. Same order as the prototype.
    'nav' => [
        'employee' => [
            'my-targets' => ['My targets', 'target'],
            'report' => ['Report accomplishments', 'edit'],
            'submissions' => ['My submissions', 'list'],
            'activities' => ['Activities & budget', 'wallet'],
            'my-report' => ['My report', 'printer'],
            'history' => ['History', 'history'],
            'settings' => ['Settings', 'settings'],
        ],
        'admin' => [
            'dashboard' => ['Dashboard', 'grid'],
            'review' => ['Review submissions', 'review'],
            'indicators' => ['Indicators', 'list'],
            'allocation' => ['Target allocation', 'sliders'],
            'reports' => ['Reports', 'chart'],
            'users' => ['Users', 'users'],
            'plans' => ['Plan years', 'calendarPlus'],
            'history' => ['History', 'history'],
            'settings' => ['Settings', 'settings'],
        ],
    ],

];
