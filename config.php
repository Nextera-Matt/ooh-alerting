<?php

declare(strict_types=1);

use MattHodges\OohAlerting\Config;

// All ids are made up.
return new Config(
    vipClientIds: ['client-101', 'client-204'],
    priorityClientIds: ['client-330'],
    watchedTicketIds: ['tk-9001'],

    // Whole words only, so list each form that should page.
    emergencyKeywords: ['down', 'downtime', 'unreachable', 'data loss', 'outage', 'outages'],

    // These silence the keyword tier only.
    skipPatterns: ['test ticket', 'please ignore'],

    // England and Wales. Extend this each year from https://www.gov.uk/bank-holidays.
    bankHolidays: [
        '2026-01-01', '2026-04-03', '2026-04-06', '2026-05-04',
        '2026-05-25', '2026-08-31', '2026-12-25', '2026-12-28',
        '2027-01-01', '2027-03-26', '2027-03-29', '2027-05-03',
        '2027-05-31', '2027-08-30', '2027-12-27', '2027-12-28',
    ],

    timezone: 'Europe/London',
    businessStartHour: 9,
    businessEndHour: 18,

    // A ticket pages at most once per window.
    dedupWindowSeconds: 1800,

    // How long an unfinished page blocks other pollers. Keep it above the notifier's timeout.
    claimLeaseSeconds: 120,
);
