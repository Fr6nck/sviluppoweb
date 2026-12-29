<?php
// Fake channel (stands in for Booking.com and Airbnb) for the calendar tests:
//   php -S 127.0.0.1:<port> tests/fake-channel.php
// /calendar.ics serves the file named in FAKE_ICS_FILE; any other name (/airbnb.ics) serves the file of that
// name in the same folder, so one fake server stands in for both channels. The word ERROR in a file makes the
// channel answer 500.
$file = (string) getenv('FAKE_ICS_FILE');
$name = basename((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if ($name !== 'calendar.ics' && preg_match('/^[a-z0-9-]+\.ics$/', $name)) {
    $file = dirname($file) . '/' . $name;
}
$body = (string) @file_get_contents($file);
if (trim($body) === 'ERROR') {
    http_response_code(500);
    echo 'channel down';
    return;
}
header('Content-Type: text/calendar; charset=utf-8');
echo $body;
