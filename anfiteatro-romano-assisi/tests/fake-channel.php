<?php
// Fake channel (stands in for Booking.com) for the calendar tests:
//   php -S 127.0.0.1:<port> tests/fake-channel.php
// Serves the file named in FAKE_ICS_FILE; the word ERROR in it makes the channel answer 500.
$body = (string) @file_get_contents((string) getenv('FAKE_ICS_FILE'));
if (trim($body) === 'ERROR') {
    http_response_code(500);
    echo 'channel down';
    return;
}
header('Content-Type: text/calendar; charset=utf-8');
echo $body;
