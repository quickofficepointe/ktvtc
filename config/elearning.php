<?php

/*
 * Online (self-paced) courses sold on ktvtc.ac.ke and delivered on the Moodle portal.
 * Values come from running `php local/kenswedenrol/cli/setup.php` on the Moodle server.
 */
return [
    // Moodle portal, e.g. https://elearning.ktvtc.ac.ke
    'moodle_url' => rtrim((string) env('MOODLE_URL', 'https://elearning.ktvtc.ac.ke'), '/'),

    // Web-service token of the "Kenswed website enrolment" service. Keep secret.
    'moodle_token' => env('MOODLE_TOKEN'),

    // Moodle role id of "Student" (printed by the setup script).
    'student_role_id' => (int) env('MOODLE_STUDENT_ROLE_ID', 5),

    // Seconds to wait for Moodle before giving up (the payment is safe; access is retried).
    'timeout' => (int) env('MOODLE_TIMEOUT', 20),

    // Payment received but the bank has not confirmed it after this many minutes: alert staff.
    'unconfirmed_alert_minutes' => (int) env('ELEARNING_UNCONFIRMED_ALERT_MINUTES', 10),
];
