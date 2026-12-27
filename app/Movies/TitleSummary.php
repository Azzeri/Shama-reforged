<?php

namespace App\Movies;

/**
 * A title the way TMDB lists it in search results and recommendations.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class TitleSummary
{
    /**
     * Constructor
     */
    public function __construct(
        public int $tmdbId,
        public MediaType $type,
        public string $title,
        public ?string $originalTitle,
        public ?string $releaseDate,
        public ?string $overview,
        public ?string $posterPath,
        public ?float $rating,
        public int $votes,
        public float $popularity,
    ) {}

    /**
     * Films carry "title" and "release_date", series "name" and "first_air_date".
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromTmdb(array $row, MediaType $type): self
    {
        $series = $type === MediaType::Series;
        $date = (string) ($row[$series ? 'first_air_date' : 'release_date'] ?? '');
        $votes = (int) ($row['vote_count'] ?? 0);

        return new self(
            tmdbId: (int) $row['id'],
            type: $type,
            title: (string) ($row[$series ? 'name' : 'title'] ?? ''),
            originalTitle: self::text($row[$series ? 'original_name' : 'original_title'] ?? null),
            releaseDate: preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null,
            overview: self::text($row['overview'] ?? null),
            posterPath: self::text($row['poster_path'] ?? null),
            rating: $votes > 0 ? round((float) ($row['vote_average'] ?? 0), 1) : null,
            votes: $votes,
            popularity: (float) ($row['popularity'] ?? 0),
        );
    }

    /**
     * Identifies the title across both TMDB number ranges, e.g. "movie-603".
     */
    public function reference(): string
    {
        return $this->type->value.'-'.$this->tmdbId;
    }

    public function year(): ?string
    {
        return $this->releaseDate === null ? null : substr($this->releaseDate, 0, 4);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
