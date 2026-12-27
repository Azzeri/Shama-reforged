@props(['rec', 'full' => false])

{{-- One line about a recommended game: release (year, or the date for upcoming ones), rating, developer; the long form adds genres. --}}
@use('App\Dashboard\Screens\PartialDateText')
@php
$release = null;
if ($rec['releaseDate'] ?? null) {
    $release = ($rec['upcoming'] ?? false)
        ? __('release :date', ['date' => PartialDateText::format($rec['releaseDate'])])
        : ($full ? PartialDateText::format($rec['releaseDate']) : substr($rec['releaseDate'], 0, 4));
}
$parts = array_filter([
    $release,
    ($rec['rating'] ?? null) !== null ? __('rating :score', ['score' => $rec['rating']]) : null,
    $rec['developer'] ?? null,
    $full ? implode(', ', $rec['genres'] ?? []) : null,
]);
@endphp
<span {{ $attributes }}>{{ implode(' · ', $parts) }}</span>
