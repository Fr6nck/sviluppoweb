<?php
// Structured data: confirmed facts only. Street address, geo, phone, check-in times and ratings
// join this list when the client confirms them.
$amenities = [];
foreach (['kitchen', 'home'] as $group) {
    foreach ($unit['amenities'][$group] as [, $key]) {
        $amenities[] = ['@type' => 'LocationFeatureSpecification', 'name' => t("amenities.$key"), 'value' => true];
    }
}
$data = [
    '@context' => 'https://schema.org',
    '@type' => 'LodgingBusiness',
    'name' => $app->setting('name'),
    'url' => $app->baseUrl() . route('home'),
    'image' => $app->baseUrl() . photo_url('ingresso'),
    'address' => array_filter([
        '@type' => 'PostalAddress',
        'streetAddress' => $app->setting('address.street'),
        'postalCode' => $app->setting('address.postcode'),
        'addressLocality' => $app->setting('address.town'),
        'addressRegion' => $app->setting('address.province'),
        'addressCountry' => $app->setting('address.country'),
    ]),
    'telephone' => $app->setting('contacts.phone'),
    'amenityFeature' => $amenities,
];
// "<" escaped so the JSON can never close the script element.
echo json_encode(array_filter($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
