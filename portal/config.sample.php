<?php
/*  DigitTech Portal — settings
    1) Copy this file and rename the copy to:  config.php   (same folder)
    2) Fill in the values below. Never share config.php — it holds your passwords and keys.  */
return [
    // Your website address (no slash at the end). If you test in a sub-folder, include it: https://digittech.in/preview
    'site_url' => 'https://digittech.in',

    // ---- Database (Hostinger hPanel → Databases → Management) ----
    'db_driver' => 'mysql',
    'db_host'   => 'localhost',
    'db_name'   => 'your_database_name',
    'db_user'   => 'your_database_user',
    'db_pass'   => 'your_database_password',

    // ---- Attendance approvals ----
    'admin_email' => 'admin@digittech.in',     // approval emails go here
    'mail_from'   => 'no-reply@digittech.in',  // create this mailbox in your hosting so emails are not marked as spam

    // ---- Admin sign-in security ----
    // true = after the password, a 6-digit code is emailed to the admin's email (set on the Employees page).
    'admin_otp' => true,

    // ---- Work shifts (employees can Log In from anywhere) ----
    'shifts' => [
        'S1' => ['name' => 'Shift 1', 'start' => '11:00', 'end' => '20:00'],   // 11 AM – 8 PM
        'S2' => ['name' => 'Shift 2', 'start' => '14:00', 'end' => '23:00'],   //  2 PM – 11 PM
    ],
    'late_grace_minutes' => 15,   // Log In up to 15 minutes after shift start still counts as on time

    // WhatsApp Cloud API (optional — leave empty to use email only). See PORTAL-SETUP.txt
    'wa_token'         => '',
    'wa_phone_id'      => '',
    'wa_admin_to'      => '916290868631',       // admin WhatsApp number with country code
    'wa_template'      => 'attendance_approval',
    'wa_template_lang' => 'en',

    // ---- AI for the voice assistant and blog drafts ----
    // OpenRouter:  ai_base_url = https://openrouter.ai/api/v1   and a key from openrouter.ai/keys
    // OpenAI:      ai_base_url = https://api.openai.com/v1      and a key from platform.openai.com  (model e.g. gpt-4o-mini)
    'ai_base_url' => 'https://openrouter.ai/api/v1',
    'ai_api_key'  => '',
    'ai_model'    => 'openai/gpt-4o-mini',

    // Blog addresses like /blog/my-post (needs .htaccess support, which almost all hosts have)
    'pretty_urls' => true,

    'debug' => false,
];
