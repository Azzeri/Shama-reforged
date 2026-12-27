<?php

namespace App\Mail;

use App\Models\MovieAvailability;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells that titles waiting in the films and series library appeared on subscribed services.
 *
 * @author Mariusz Waloszczyk
 */
final class NewOnSubscriptions extends Mailable
{
    /**
     * Constructor
     *
     * @param  Collection<int, MovieAvailability>  $news
     */
    public function __construct(
        public readonly Collection $news,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Shama — new in your subscriptions'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.movies.new-on-subscriptions', with: ['titles' => $this->titles()]);
    }

    /**
     * One entry per title with all the services it appeared on.
     *
     * @return list<array{title: string, year: int|null, services: list<string>, url: string}>
     */
    public function titles(): array
    {
        $titles = [];
        foreach ($this->news->groupBy('movie_title_id') as $rows) {
            $title = $rows->first()->title;
            $titles[] = [
                'title' => $title->title,
                'year' => $title->year(),
                'services' => array_values($rows->map(
                    static fn (MovieAvailability $row): string => $row->provider_name,
                )->all()),
                'url' => route('movies.show', $title),
            ];
        }

        return $titles;
    }
}
