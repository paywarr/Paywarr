<?php

namespace Paywarr\Studio;

/** Turns checked parts into HTML. Everything from a document or a record is escaped here. */
final class Draw
{
    /** @param array<string, mixed> $document already validated @param array|null $shelves the storefront's cards; null in a preview */
    public function __construct(private array $document, private string $design, private Audience $audience, private ?array $shelves) {}

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function note(string $text): string
    {
        return '<p class="pw-studio-note">' . self::escape($text) . '</p>';
    }

    /** @param array<int, array<string, mixed>> $nodes */
    public function nodes(array $nodes, string $within = ''): string
    {
        $html = '';
        foreach ($nodes as $node) {
            $widget = Layout::widgets()[$node['type']] ?? null;
            if ($widget !== null && Layout::visible($node, $this->audience)) {
                $html .= $this->node($node, $widget, $within);
            }
        }

        return $html;
    }

    private function node(array $node, array $widget, string $within): string
    {
        $props = $node['props'] ?? [];
        $variant = $node['variant'] ?? $widget['variants'][0];
        if (!in_array($variant, $widget['variants'], true) || (isset($widget['designs'][$variant]) && !in_array($this->design, $widget['designs'][$variant], true))) {
            $variant = $widget['variants'][0];
        }
        $id = 'data-node="' . $node['id'] . '"';
        $effect = $node['effect'] ?? 'none';
        if ($effect !== 'none' && ($this->document['motion'] ?? '') !== 'off' && isset(Layout::effects()[$effect])) {
            $id .= ' data-effect="' . $effect . '"';
        }
        $say = fn (string $key): string => Details::text($props[$key] ?? '', $this->audience);
        $type = $node['type'];

        if (isset($widget['render']) || isset($widget['draw'][$variant])) {
            return $this->audience->readOnly() ? '' : $this->contributed($widget, $widget['draw'][$variant] ?? $widget['render'], $props, $variant, $id);
        }
        if ($widget['policy'] === 'owner') {
            $heading = '<h2>' . ($say('title') ?: self::escape(__($widget['name']))) . '</h2>';
            if (isset(MediaFragments::SOURCES[$type]) && $this->audience->isLive() && !$this->audience->readOnly()) {
                return $this->audience->mediaEnabled($type)
                    ? "<section $id class=\"pw-studio-widget pw-studio-$variant\">$heading<div data-studio-media id=\"studio-$within{$node['id']}\" aria-live=\"polite\">" . self::note(__('Loading')) . '</div></section>' : '';
            }
            $rows = $this->audience->rows($type);
            if ($rows === null) {
                return '';
            }
            $answer = isset($widget['states']['loading']) ? $this->audience->answer() : 'ready';
            if ($answer === 'loading' || $answer === 'away') {
                return "<section $id class=\"pw-studio-widget pw-studio-$variant\">$heading" . self::note(__($answer === 'away' ? 'Unavailable' : 'Loading')) . '</section>';
            }
            $rows = $answer === 'empty' ? [] : $rows;
            $count = $type === 'stats.spend' ? count($rows) : $props['count'] ?? 5;

            return "<section $id class=\"pw-studio-widget pw-studio-$variant\">$heading" . self::rows($type, array_slice($rows, 0, $count), $variant) . ($answer === 'stale' ? self::note(__('Last known data')) : '') . '</section>';
        }
        $text = $say('text');
        $title = $say('title');
        $inside = fn (): string => $this->nodes($node['children'] ?? [], $within);

        return match ($type) {
            'core.text' => $this->text($id, $variant, $title, $text),
            'core.banner' => $text === '' ? '' : "<aside $id class=\"pw-studio-card pw-studio-banner pw-studio-$variant\"><p>" . ($variant === 'strong' ? "<strong>$text</strong>" : $text) . '</p>' . $this->button($props, 'button') . '</aside>',
            'core.divider' => $variant === 'space' ? "<div $id class=\"pw-studio-space\"></div>" : "<hr $id>",
            'core.hero' => $title . $text === '' ? '' : "<section $id class=\"pw-studio-hero pw-studio-$variant\"><div>" . ($title === '' ? '' : "<h2>$title</h2>") . ($text === '' ? '' : "<p>$text</p>") . $this->button($props, 'button') . '</div>'
                . ($variant === 'picture' ? $this->picture('art_front', '') : '') . '</section>',
            'core.button' => $this->button($props, 'text', $id, $variant),
            'core.faq' => $title === '' ? '' : "<details $id class=\"pw-studio-card\"" . ($variant === 'open' ? ' open' : '') . "><summary>$title</summary><p>$text</p></details>",
            'core.image' => trim($props['alt'] ?? '') === '' ? '' : $this->picture($props['image'] ?? 'art_front', $props['alt'], "$id class=\"pw-studio-$variant\""),
            'core.section' => ($html = $inside()) === '' && $this->shelves !== null ? '' : "<section $id class=\"pw-studio-section pw-studio-" . ($props['align'] ?? 'start') . " pw-studio-$variant pw-studio-tone-" . ($props['tone'] ?? 'page') . "\">$html</section>",
            'core.grid', 'core.columns' => ($html = $inside()) === '' && $this->shelves !== null ? '' : "<div $id class=\"pw-studio-grid pw-studio-" . ($props['columns'] ?? 2) . " pw-studio-$variant\">$html</div>",
            'core.shared' => $within !== '' || !isset($this->document['shared'][$node['ref']]) || ($html = $this->nodes([$this->document['shared'][$node['ref']]['node']], $node['id'] . '.')) === '' ? '' : "<div $id class=\"pw-studio-shared\">$html</div>",
            'shop.plans' => $this->plans($props['count'] ?? 3, $variant, $title, $id),
            default => '',
        };
    }

    private function text(string $id, string $variant, string $title, string $text): string
    {
        if ($title . $text === '') {
            return '';
        }
        if ($variant === 'heading') {
            return "<h2 $id>" . ($title ?: $text) . '</h2>' . ($title !== '' && $text !== '' ? "<p>$text</p>" : '');
        }
        if ($title === '' && $variant === 'body') {
            return "<p $id>$text</p>";
        }

        return "<div $id class=\"pw-studio-text" . ($variant === 'card' ? ' pw-studio-card' : '') . '">' . ($title === '' ? '' : "<h2>$title</h2>") . ($text === '' ? '' : "<p>$text</p>") . '</div>';
    }

    private function button(array $props, string $words, string $id = '', string $variant = 'filled'): string
    {
        $label = trim($props[$words] ?? '');
        $link = $label === '' ? null : Links::url($props['link'] ?? 'shop');
        if ($link === null) {
            return '';
        }

        return '<a ' . ($id === '' ? '' : "$id ") . "class=\"pw-studio-button pw-studio-$variant\" href=\"" . self::escape($link) . '"' . (str_starts_with(strtolower($link), 'https:') && Links::outside($props['link'] ?? 'shop') ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . self::escape($label) . '</a>';
    }

    /** Only raster files already configured by the native design, never a document-supplied path. */
    private function picture(string $field, string $alt, string $id = 'class="pw-studio-art"'): string
    {
        $file = config("settings.theme_{$this->design}_$field");

        return is_string($file) && preg_match('~^(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.(?:png|webp|jpe?g)$~iD', $file)
            ? "<img $id loading=\"lazy\" alt=\"" . self::escape(trim($alt)) . "\" src=\"/storage/$file\">" : '';
    }

    /** Only product cards prepared by the native storefront. Null denotes a synthetic preview. */
    private function plans(int $count, string $variant, string $title, string $id): string
    {
        $shelves = $this->shelves ?? [['products' => [
            ['name' => 'Starter', 'price' => '€5', 'period' => __('monthly'), 'url' => '#'],
            ['name' => 'Family', 'price' => '€12', 'period' => __('monthly'), 'url' => '#'],
            ['name' => 'Business', 'price' => '€90', 'period' => __('yearly'), 'url' => '#'],
        ]]];
        $items = '';
        foreach ($shelves as $shelf) {
            foreach ($shelf['products'] as $product) {
                $items .= '<li><a class="pw-studio-card" href="' . self::escape($product['url']) . '"><strong>' . self::escape($product['name']) . '</strong><span class="pw-studio-price">'
                    . self::escape($product['price'] ?? __('Unavailable')) . ' <small>' . self::escape($product['period']) . '</small></span></a></li>';
                if (--$count === 0) {
                    break 2;
                }
            }
        }

        return $items === '' ? '' : "<section $id><h2>" . ($title ?: self::escape(__('Plans'))) . "</h2><ul class=\"pw-studio-plans pw-studio-$variant\">$items</ul></section>";
    }

    private function contributed(array $widget, callable $render, array $props, string $variant, string $id): string
    {
        if ($widget['policy'] === 'owner' && $this->audience->stage() === 'guest') {
            return '';
        }
        foreach ($widget['capabilities'] as $need) {
            if ($this->audience->isLive() && !Capabilities::has($need)) {
                return '';
            }
        }
        try {
            $html = $render($props + array_column($widget['fields'], 'default', 'id'), $this->audience, $variant);
        } catch (\Throwable $error) {
            // One extension's fault must not take the customer's page with it.
            if (function_exists('report')) {
                report($error);
            }

            return '';
        }

        return is_string($html) && $html !== '' ? "<div $id class=\"pw-studio-widget pw-studio-$variant\">$html</div>" : '';
    }

    /** Rows as Audience::rows() has them, in the form that suits what they are. */
    public static function rows(string $type, array $rows, string $variant): string
    {
        if (!$rows) {
            return self::note(__('No records'));
        }
        $figure = in_array($type, ['shop.credit', 'shop.renewal', 'stats.spend', 'stats.minutes'], true);
        $posters = in_array($variant, ['wide', 'posters'], true);
        $html = '';
        foreach ($rows as $row) {
            $row += ['note' => '', 'value' => '', 'state' => ''];
            [$title, $note, $value] = [self::escape($row['title']), self::escape($row['note']), self::escape($row['value'])];
            $url = is_string($row['url'] ?? null) && preg_match('~^(?:https?://|/|#)~i', $row['url']) ? self::escape($row['url']) : '';
            if ($figure) {
                $big = $type === 'shop.renewal' ? $value : $title;
                $small = $type === 'shop.renewal' ? implode(', ', array_filter([$title, $note])) : $note;
                $bars = '';
                if ($variant === 'bars' && !empty($row['bars'])) {
                    $most = max(1, ...$row['bars']);
                    foreach ($row['bars'] as $day) {
                        $bars .= '<i style="height:' . (int) round($day / $most * 100) . '%"></i>';
                    }
                    $bars = "<span class=\"pw-studio-bars\" aria-hidden=\"true\">$bars</span>";
                }
                $html .= "<li class=\"pw-studio-card\"><span class=\"pw-studio-figure\" data-count>$big</span>" . ($small === '' ? '' : "<small>$small</small>") . "$bars</li>";

                continue;
            }
            $meter = isset($row['percent']) ? '<span class="pw-studio-meter" aria-hidden="true"><i style="width:' . (int) $row['percent'] . '%"></i></span>' : '';
            $src = is_string($row['src'] ?? null) && preg_match('~^(?:https?://|/)~i', $row['src']) ? '<img src="' . self::escape($row['src']) . '" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">' : '';
            $art = $posters && !empty($row['art']) ? '<span class="pw-studio-poster">' . $src . $meter . '</span>' : '';
            $name = $url === '' ? "<strong>$title</strong>" : "<a href=\"$url\"" . ($url[0] === 'h' && !empty($row['art']) ? ' target="_blank" rel="noopener"' : '') . "><strong>$title</strong></a>";
            $html .= '<li' . ($posters ? '' : ' class="pw-studio-row"') . ">$art<span class=\"pw-studio-grow\">$name" . ($note === '' ? '' : "<small>$note</small>") . ($art === '' ? $meter : '') . '</span>'
                . ($value === '' ? '' : '<span class="pw-studio-value' . ($row['state'] === '' ? '' : " is-{$row['state']}") . "\">$value</span>") . '</li>';
        }
        $kind = $figure ? 'pw-studio-figures' : ($posters ? 'pw-studio-posters' : (in_array($variant, ['card', 'rings', 'metal'], true) ? 'pw-studio-tiles' : 'pw-studio-list-box pw-studio-card'));

        return "<ul class=\"$kind\">$html</ul>";
    }
}
