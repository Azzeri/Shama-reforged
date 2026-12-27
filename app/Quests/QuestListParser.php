<?php

declare(strict_types=1);

namespace App\Quests;

use DOMDocument;
use DOMElement;
use DOMNameSpaceNode;
use DOMNode;
use DOMNodeList;
use DOMXPath;

/**
 * Reads the quests out of the HTML of a UESP quest list page.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class QuestListParser
{
    private const JUNK = [
        '//*[@id="toc"]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " toc ")]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " navbox ")]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " mw-editsection ")]',
    ];

    private const HEADLINE = './/*[contains(concat(" ", normalize-space(@class), " "), " mw-headline ")]';

    private const HEADINGS = ['h2', 'h3', 'h4'];

    private const HEADING_ABOVE = 'ancestor::h2 | ancestor::h3 | ancestor::h4';

    private const TEXT = './/text()[not(ancestor::script or ancestor::style or ancestor::template)]';

    private const HEADER_PATTERN = '/^(?P<giver>.+?)[\'’]s?\s+Quests\b[,\s]*(?P<place>.*)$/u';

    private const DEFAULT_SECTION = 'Other Quests';

    private const DEFAULT_GROUP = 'Other';

    /**
     * Quest rows in page order: section (h2), group (h3), table header, name, description, url.
     *
     * @return list<array<string, string>>
     */
    public function parse(string $html, QuestSource $source): array
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        foreach (self::JUNK as $query) {
            foreach (iterator_to_array($this->query($xpath, $query)) as $junk) {
                if ($junk instanceof DOMElement) {
                    $junk->parentNode?->removeChild($junk);
                }
            }
        }

        $rows = [];
        $seen = [];
        $section = null;
        $group = null;
        $header = $giver = $place = '';

        foreach ($this->query($xpath, '//h2 | //h3 | //h4 | //tr | //li') as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($element->tagName);

            if (in_array($tag, self::HEADINGS, true)) {
                $text = $this->headingText($xpath, $element);

                if ($tag === 'h2') {
                    $section = $text !== '' ? $text : self::DEFAULT_SECTION;
                    $group = null;
                } else {
                    $group = $text;
                }

                $header = $giver = $place = '';

                continue;
            }

            if ($section === null) {
                continue;
            }

            if ($tag === 'tr') {
                if ($this->query($xpath, './/tr | .//li', $element)->length > 0) {
                    continue;
                }

                $text = $this->text($xpath, $element);

                if ($text !== '') {
                    $header = $text;
                    $giver = $place = '';

                    if (preg_match(self::HEADER_PATTERN, $text, $match) === 1) {
                        $giver = $this->trim($match['giver']);
                        $place = trim($match['place'], ' ,');
                    }
                }

                continue;
            }

            $link = $this->questLink($xpath, $element, $source);

            if ($link === null || $this->query($xpath, self::HEADING_ABOVE, $element)->length > 0) {
                continue;
            }

            $full = $this->text($xpath, $element);
            $name = $this->text($xpath, $link);

            if (! str_starts_with($full, $name)) {
                continue;
            }

            $seenKey = json_encode([$section, $group, $header, $name]);

            if (isset($seen[$seenKey])) {
                continue;
            }

            $seen[$seenKey] = true;
            $href = $link->getAttribute('href');
            $description = (string) preg_replace('/^[ :–\-]+/u', '', substr($full, strlen($name)));

            $rows[] = [
                Field::PAGE => self::pageFromHref($href),
                Field::SECTION => $section,
                Field::GROUP => $this->firstFilled($group, $section, self::DEFAULT_GROUP),
                Field::HEADER => $header,
                Field::GIVER => $giver,
                Field::PLACE => $place,
                Field::NAME => $name,
                Field::DESCRIPTION => $this->trim($description),
                Field::URL => UespClient::BASE.$href,
            ];
        }

        return $rows;
    }

    /** Wiki page name of a link: "/wiki/Tamriel_Rebuilt:Some_Quest#part" gives "Tamriel_Rebuilt:Some_Quest". */
    public static function pageFromHref(string $href): string
    {
        if (str_starts_with($href, UespClient::BASE)) {
            $href = substr($href, strlen(UespClient::BASE));
        }

        if (str_starts_with($href, UespClient::WIKI_PATH)) {
            $href = substr($href, strlen(UespClient::WIKI_PATH));
        }

        return str_replace(' ', '_', rawurldecode(explode('#', $href)[0]));
    }

    private function headingText(DOMXPath $xpath, DOMElement $heading): string
    {
        $headline = $this->query($xpath, self::HEADLINE, $heading)->item(0);
        $text = $this->text($xpath, $headline instanceof DOMElement ? $headline : $heading);

        return $this->trim((string) preg_replace('/^\d+(\.\d+)*\s*/u', '', $text));
    }

    /** First link of the element that leads to a quest page of the project. */
    private function questLink(DOMXPath $xpath, DOMElement $scope, QuestSource $source): ?DOMElement
    {
        $pattern = '/^'.preg_quote(UespClient::WIKI_PATH.$source->prefix(), '/').'[^#?]+$/';

        foreach ($this->query($xpath, './/a[@href]', $scope) as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $href = $link->getAttribute('href');
            $classes = preg_split('/\s+/', $link->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            $missing = str_contains($href, 'redlink=1') || in_array('new', $classes, true);

            if (preg_match($pattern, $href) !== 1 || $missing) {
                continue;
            }

            $page = self::pageFromHref($href);

            if ($page === $source->listPage() || str_contains($page, ':Category')) {
                continue;
            }

            return $link;
        }

        return null;
    }

    /** Text of a node without scripts and styles, with every run of white space turned into one space. */
    private function text(DOMXPath $xpath, DOMNode $node): string
    {
        $text = '';

        foreach ($this->query($xpath, self::TEXT, $node) as $part) {
            $text .= $part->nodeValue;
        }

        return $this->trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function trim(string $text): string
    {
        return (string) preg_replace('/^\s+|\s+$/u', '', $text);
    }

    private function firstFilled(?string ...$values): string
    {
        foreach ($values as $value) {
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @return DOMNodeList<DOMNameSpaceNode|DOMNode>
     */
    private function query(DOMXPath $xpath, string $expression, ?DOMNode $context = null): DOMNodeList
    {
        $nodes = $xpath->query($expression, $context);

        return $nodes === false ? new DOMNodeList : $nodes;
    }
}
