<?php

$source = file_get_contents(__DIR__.'/../app/Http/Controllers/UserApiController.php');
if ($source === false || ! preg_match('/public function apiBooking\b(.*?)Appointment::create\(\$data\);/s', $source, $matches)) {
    throw new RuntimeException('Could not locate appointment creation');
}
foreach (['illness_information', 'drug_effect', 'note'] as $field) {
    if (! str_contains($matches[1], "'{$field}' => 'bail|nullable'") ||
        ! str_contains($matches[1], "\$data['{$field}'] ??= '';")) {
        throw new RuntimeException("Optional booking text must accept omission/null and supply a non-null database value: {$field}");
    }
}

echo "PASS: optional appointment text is normalized before persistence, without overwriting supplied text\n";
