<?php

declare(strict_types=1);

namespace App\Quests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * UESP access: the quest list of a project and page revision lookups.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class UespClient
{
    public const BASE = 'https://en.uesp.net';

    public const WIKI_PATH = '/wiki/';

    public const API = self::BASE.'/w/api.php';

    private const USER_AGENT = 'quest-checklist/2.0 (personal, non-commercial use)';

    private const PAUSE_MS = 200;

    private const TIMEOUT_SECONDS = 30;

    private const BATCH = 50;

    private const QUERY = 'query';

    private const PAGES = 'pages';

    private const TITLE = 'title';

    private const FROM = 'from';

    private const TO = 'to';

    /**
     * Constructor
     */
    public function __construct(private QuestListParser $parser) {}

    /**
     * Quest rows of the project's list page and the revision of that page.
     *
     * @return array{0: list<array<string, string>>, 1: int|null}
     */
    public function fetchList(QuestSource $source): array
    {
        $data = $this->get([
            'action' => 'parse',
            'page' => $source->listPage(),
            'prop' => 'text|revid',
            'redirects' => 1,
        ]);

        $parse = is_array($data['parse'] ?? null) ? $data['parse'] : [];
        $revision = $parse['revid'] ?? null;

        return [
            $this->parser->parse((string) ($parse['text'] ?? ''), $source),
            is_numeric($revision) ? (int) $revision : null,
        ];
    }

    /**
     * For every page: the page it leads to after redirects and its last revision (null when missing).
     *
     * @param  list<string>  $pages
     * @return array<string, array{page: string, rev: int|null}>
     */
    public function pageRevisions(array $pages): array
    {
        $result = [];

        foreach (array_chunk(array_values(array_unique($pages)), self::BATCH) as $chunk) {
            $query = $this->get([
                'action' => self::QUERY,
                'prop' => 'info',
                'redirects' => 1,
                'titles' => implode('|', array_map(self::asTitle(...), $chunk)),
            ])[self::QUERY] ?? [];

            $normalized = array_column($query['normalized'] ?? [], self::TO, self::FROM);
            $redirects = array_column($query['redirects'] ?? [], self::TO, self::FROM);
            $info = array_column($query[self::PAGES] ?? [], null, self::TITLE);

            foreach ($chunk as $page) {
                $title = self::asTitle($page);
                $title = (string) ($normalized[$title] ?? $title);
                $title = (string) ($redirects[$title] ?? $title);
                $found = $info[$title] ?? [];
                $missing = ! empty($found['missing']) || ! isset($found['lastrevid']);

                $result[$page] = [
                    Field::PAGE => str_replace(' ', '_', $title),
                    Field::REV => $missing ? null : (int) $found['lastrevid'],
                ];
            }
        }

        return $result;
    }

    /** Revision of a page as it was at the given time, null when the page did not exist yet. */
    public function revisionAt(string $page, string $isoTime): ?int
    {
        $query = $this->get([
            'action' => self::QUERY,
            'prop' => 'revisions',
            'titles' => self::asTitle($page),
            'rvlimit' => 1,
            'rvstart' => $isoTime,
            'rvdir' => 'older',
            'rvprop' => 'ids',
        ])[self::QUERY] ?? [];

        $revision = $query[self::PAGES][0]['revisions'][0]['revid'] ?? null;

        return is_numeric($revision) ? (int) $revision : null;
    }

    /**
     * @param  array<string, int|string>  $params
     * @return array<string, mixed>
     */
    private function get(array $params): array
    {
        Sleep::for(self::PAUSE_MS)->milliseconds();

        try {
            $data = Http::withUserAgent(self::USER_AGENT)
                ->timeout(self::TIMEOUT_SECONDS)
                ->get(self::API, [...$params, 'format' => 'json', 'formatversion' => 2])
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException $e) {
            throw new UespUnavailable($e->getMessage(), previous: $e);
        }

        if (! is_array($data)) {
            throw new UespUnavailable('UESP API answered with something that is not JSON');
        }

        if (isset($data['error'])) {
            throw new UespUnavailable('UESP API error: '.json_encode($data['error']));
        }

        return $data;
    }

    private static function asTitle(string $page): string
    {
        return str_replace('_', ' ', $page);
    }
}
