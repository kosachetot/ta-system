<?php

return [
    /*
     * HRIS sections.id of the ICT unit. Employees whose current section is this one use the full
     * system (dashboard, all requests, audit trail); everyone else can only file and track requests.
     */
    'ict_section_id' => 15,

    /*
     * Local time zone of the office. The app itself runs on UTC, so every time the server records
     * on a request (Start, Complete, auto-confirm) is taken in this zone.
     */
    'timezone' => 'Asia/Manila',

    /*
     * Office hours, Monday to Friday. The auto-confirm wait only counts time inside these hours.
     * Holidays are not known to the system, so they count as working days.
     */
    'office_start' => '08:00',
    'office_end' => '17:00',

    /*
     * After ICT presses Complete, the employee has this many office-hour minutes to answer
     * "Is it fixed?". With no answer, the request is confirmed automatically.
     */
    'auto_confirm_minutes' => 60,

    /*
     * After an automatic confirmation, the employee can still "Report a problem" for this many
     * working days. After that, a new problem needs a new request.
     */
    'report_problem_days' => 3,

    /*
     * Requests from employees holding these HRIS positions (positions.position) are High priority.
     * The priority is set from the requesting personnel when a request is saved.
     */
    'high_priority_positions' => [
        'DIRECTOR IV',
        'DIRECTOR III',
        'CHIEF ADMINISTRATIVE OFFICER',
        'SUPERVISING ADMINISTRATIVE OFFICER',
        'ATTORNEY III',
        'ACCOUNTANT III',
        'ADMINISTRATIVE OFFICER V',
        'HEALTH EDUCATION & PROMOTION OFFICER III',
        'PLANNING OFFICER III',
        'TRAINING SPECIALIST III',
        'COMPUTER MAINTENANCE TECHNOLOGIST III',
    ],
];
