<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use App\Models\Extension;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Spatie\Color\Contrast;
use Spatie\Color\Factory;
use Throwable;
use Paywarr\Studio\Documents;
use Paywarr\Studio\Layout;
use Paywarr\Studio\Look;
use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;

/**
 * The designs in themes/, the fields of their theme.php, and their values:
 * published in Paymenter's settings ("theme_<design>_<field>", what theme()
 * reads), the draft and the earlier versions in this extension's own settings
 * ("draft_<design>", "version:<design>:<number>").
 */
final class Designs
{
    /** Field types the studio edits; secrets stay in Settings → Theme. */
    private const TYPES = ['select', 'tags', 'text', 'textarea', 'markdown', 'email', 'time', 'number', 'color', 'checkbox', 'file'];

    /** Listeners get the design's directory and return a list of fields, written as in theme.php; they read them with theme(). */
    public const EVENT = 'paywarr.theme-fields';

    /** Earlier versions kept per design. */
    private const VERSIONS = 20;

    /** @return array<string, string> directory => name */
    public static function all(): array
    {
        $designs = [];
        foreach (glob(base_path('themes/*/theme.php')) ?: [] as $file) {
            $designs[basename(dirname($file))] = (string) ((require $file)['name'] ?? basename(dirname($file)));
        }

        return $designs;
    }

    /** @return array<string, array<string, mixed>> field name => the field as theme.php has it */
    public static function fields(string $design): array
    {
        $fields = [];
        $lists = [self::theme($design)['settings'] ?? [], ...array_filter(Event::dispatch(self::EVENT, [$design]) ?? [], 'is_array')];
        foreach (array_merge(...array_map('array_values', $lists)) as $field) {
            // The design's own field wins over an extension's with the same name.
            if (is_array($field) && !in_array($field['name'] ?? '', ['studio_layout', 'studio_previous'], true) && in_array($field['type'] ?? '', self::TYPES, true) && preg_match('/^[a-z][a-z0-9_-]{0,60}$/iD', (string) ($field['name'] ?? '')) && !isset($fields[$field['name']])) {
                // A file with a fixed name would replace the published one while it is only in a draft.
                unset($field['file_name']);
                $fields[$field['name']] = $field;
            }
        }

        return $fields;
    }

    /** @return array<string, string> part of a page ("button", "card") => its CSS selector in this design */
    public static function parts(string $design): array
    {
        $parts = self::theme($design)['parts'] ?? [];
        foreach (self::fields($design) as $name => $field) {
            // A field can bring its own place instead of naming one of the design's.
            if (isset($field['selector']) && !isset($field['part'])) {
                $parts[$name] = (string) $field['selector'];
            }
        }

        return $parts;
    }

    /** What theme.php returns. @return array<string, mixed> */
    public static function theme(string $design): array
    {
        abort_unless(isset(self::all()[$design]), 404);

        return (static fn (string $file) => require $file)(base_path("themes/$design/theme.php"));
    }

    /** The values a list accepts; null when the field is not a list, or a list made while it runs. @return array<int, string>|null */
    private static function choices(array $field): ?array
    {
        if ($field['type'] !== 'select' || !is_array($options = $field['options'] ?? null)) {
            return null;
        }
        $keys = [];
        foreach ($options as $key => $option) {
            $keys[] = (string) (is_array($option) ? $option['value'] ?? '' : (array_is_list($options) ? $option : $key));
        }

        return $keys;
    }

    /** @return array<string, mixed> */
    public static function defaults(string $design): array
    {
        return self::clean($design, []);
    }

    /** @return array<string, mixed> */
    public static function published(string $design): array
    {
        $rows = self::rows($design);

        return self::clean($design, array_map(fn (string $key) => $rows[$key]->value ?? null, self::keys($design)));
    }

    /** Only the design's own fields, each with a value of its kind. */
    public static function clean(string $design, array $values): array
    {
        $clean = [];
        foreach (self::fields($design) as $name => $field) {
            $value = $values[$name] ?? $field['default'] ?? null;
            $choices = self::choices($field);
            if ($choices !== null && empty($field['multiple']) && is_scalar($value) && !in_array((string) $value, $choices, true)) {
                $value = $field['default'] ?? null;
            }
            $clean[$name] = match (true) {
                $field['type'] === 'checkbox' => (bool) $value,
                $field['type'] === 'color' => self::color($value, $field['color_mode'] ?? 'hsl') ?? (string) ($field['default'] ?? ''),
                $field['type'] === 'tags' || ($field['multiple'] ?? false) => array_values(array_filter(is_string($value) ? (array) json_decode($value, true) : (array) $value, fn ($one) => is_scalar($one) && ($choices === null || in_array((string) $one, $choices, true)))),
                // A picture still being uploaded is not a path yet.
                $field['type'] === 'file' => is_string($value) ? $value : '',
                default => is_scalar($value) ? (string) $value : '',
            };
        }

        return $clean;
    }

    /**
     * The color pairs the design lists under "contrast" in its theme.php
     * ([text field, background field, lowest ratio, the values it is about]) that are too close to read.
     *
     * @return array<int, string>
     */
    public static function unreadable(string $design, array $values): array
    {
        $fields = self::fields($design);
        $values = self::clean($design, $values);
        $found = [];
        foreach (self::theme($design)['contrast'] ?? [] as $pair) {
            [$text, $background, $lowest] = $pair;
            if (array_diff_assoc($pair[3] ?? [], array_filter($values, 'is_string'))) {
                continue;
            }
            $ratio = Contrast::ratio(Factory::fromString($values[$text]), Factory::fromString($values[$background]));
            if ($ratio < $lowest) {
                $found[] = sprintf('"%s" on "%s" is %.1f:1, and needs %.1f:1', $fields[$text]['label'], $fields[$background]['label'], $ratio, $lowest);
            }
        }

        return $found;
    }

    /** @return array{values: array<string, mixed>, layout?: ?int, rev: string, by: int, at: int}|null */
    public static function draft(string $design): ?array
    {
        $draft = self::extension()->settings()->where('key', "draft_$design")->first()?->value;

        return is_array($draft) ? ['values' => self::clean($design, $draft['values'] ?? [])] + $draft : null;
    }

    /** A publication or discard must never take an editor back to the initial null revision. */
    public static function revision(string $design, ?string $generation, array $published, ?string $active): string
    {
        return hash('sha256', serialize([$design, $generation, $published, $active]));
    }

    /** Read the values and their guard together. Use database settings, not the request's theme cache. */
    public static function snapshot(string $design): array
    {
        return DB::transaction(function () use ($design) {
            $draft = self::draft($design);
            $generation = $draft['rev'] ?? self::extension()->settings()->where('key', "generation_$design")->first()?->value;
            $prefix = "theme_{$design}_";
            $rows = Setting::whereNull('settingable_type')->where('key', 'like', $prefix . '%')->get()
                ->filter(fn (Setting $row) => str_starts_with($row->key, $prefix))->keyBy('key')->sortKeys();
            $published = self::clean($design, array_map(fn (string $key) => $rows[$key]->value ?? null, self::keys($design)));
            $liveId = (int) ($rows[$prefix . 'studio_layout']->value ?? 0);
            // Defaults and extension fields can vary between requests. Guard the stored state only.
            $persisted = $rows->map(fn (Setting $row) => [$row->getRawOriginal('type'), $row->getRawOriginal('value')])->all();
            $layoutId = (int) ($draft['layout'] ?? $liveId);
            // What customers see when the published one cannot be read is what an editor starts from then (themes/paywarr/data/studio.php).
            $live = self::readable($design, $liveId) ?? self::readable($design, (int) ($rows[$prefix . 'studio_previous']->value ?? 0)) ?? self::layout($design, 0);
            $active = Setting::whereNull('settingable_type')->where('key', 'theme')->first()?->value;

            return [
                'draft' => $draft,
                'published' => $published,
                'live' => $live, 'layout' => $layoutId === $liveId ? $live : self::readable($design, $layoutId),
                'liveBroken' => $liveId > 0 && self::readable($design, $liveId) === null,
                'revision' => self::revision($design, $generation, $persisted, $active),
            ];
        });
    }

    private static function pointer(string $design, string $field): ?Setting
    {
        return Setting::whereNull('settingable_type')->where('key', "theme_{$design}_$field")->first();
    }

    public static function layout(string $design, int $id): array
    {
        require_once base_path('themes/paywarr/data/studio/Documents.php');

        return Documents::read($design, $id);
    }

    /** Null for a document that cannot be read: damaged, or made by a newer Paywarr. */
    private static function readable(string $design, int $id): ?array
    {
        try {
            return self::layout($design, $id);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** The document of a draft as it is stored, for the owner to keep when Studio cannot open it. $owner: a design, or copyOwner(). */
    public static function rawDraft(string $owner): ?string
    {
        $id = self::extension()->settings()->where('key', "draft_$owner")->first()?->value['layout'] ?? null;

        return $id ? DB::table('paywarr_layouts')->where('design', $owner)->where('id', $id)->value('document') : null;
    }

    /** Parts of extensions that are away may stay as they were, and only those (Layout::unknown). */
    private static function known(string $design, ?array ...$more): array
    {
        $state = self::snapshot($design);

        return array_merge(...array_map(fn (?array $doc) => $doc ? Layout::unknown($doc) : [], [$state['live'], $state['layout'], ...$more]));
    }

    /** The design's own choice of how much moves, which data/movement.php reads. */
    public static function movementField(string $design): ?string
    {
        $fields = self::fields($design);
        foreach (['movement', str_replace(['paywarr-', '-'], ['', '_'], $design) . '_effects'] as $name) {
            if (isset($fields[$name])) {
                return $name;
            }
        }

        return null;
    }

    /** Movement has one owner, the design's own field: a document's choice is written there, and read from there. */
    private static function moved(string $design, array $values, ?array $document): array
    {
        $field = self::movementField($design);

        return $field && isset($document['motion']) ? [$field => $document['motion']] + $values : $values;
    }

    /** Paywarr Seasons, when it is on. */
    private static function seasons(): ?Extension
    {
        return class_exists(PaywarrSeasons::class) ? Extension::where('extension', 'PaywarrSeasons')->where('type', 'other')->where('enabled', true)->first() : null;
    }

    /** @return array{now: string, choices: array<string, string>}|null null without Paywarr Seasons */
    public static function season(): ?array
    {
        $seasons = self::seasons();

        return $seasons ? ['now' => (string) ($seasons->settings()->where('key', 'effect')->first()?->value ?: 'auto'),
            'choices' => ['auto' => __('Follows the calendar'), 'off' => __('None')] + array_map(fn (string $name) => __($name), PaywarrSeasons::EFFECTS)] : null;
    }

    /** The design's own colours as a document writes them: name => #rrggbb. $dark: the second set of a design that is both. */
    public static function base(string $design, array $values, bool $dark = false): array
    {
        $found = [];
        foreach (['accent' => 'primary', 'onAccent' => 'on-primary', 'background' => 'background', 'surface' => 'background-secondary', 'ink' => 'base', 'muted' => 'muted', 'line' => 'neutral'] as $token => $name) {
            $value = $values[($dark ? 'dark-' : 'night-') . $name] ?? null;
            if ($value && ($hex = self::color($value, 'hex')) !== null) {
                $found[$token] = strtolower(substr($hex, 0, 7));
            }
        }

        return $found;
    }

    /** @return array<int, array<string, mixed>> what keeps this from being published; "text" for the owner */
    public static function problems(string $design, array $values, array $document): array
    {
        require_once base_path('themes/paywarr/data/studio/Documents.php');
        $found = array_map(fn (string $text) => ['kind' => 'colour', 'text' => $text], self::unreadable($design, self::moved($design, $values, $document)));
        $values = self::clean($design, $values);
        $seen = Look::unreadable($document, self::base($design, $values));
        if (!empty(self::theme($design)['modes'])) {
            $night = $document;
            $night['tokens'] = ($document['at']['dark']['tokens'] ?? []) + array_diff_key($document['tokens'] ?? [], array_flip(Look::colors()));
            $seen = array_merge($seen, Look::unreadable($night, self::base($design, $values, true)));
        }
        foreach ($seen as $pair) {
            $found[] = ['kind' => 'colour', 'page' => $pair['where'], 'token' => $pair['text'], 'text' => __(':text on :on is :ratio to 1 and needs :least', [
                'text' => __(Look::TOKENS[$pair['text']]['name']), 'on' => __(Look::TOKENS[$pair['on']]['name']), 'ratio' => $pair['ratio'], 'least' => $pair['least'],
            ])];
        }
        foreach (Layout::cssProblems($document) as $wrong) {
            $found[] = ['kind' => 'css', 'where' => $wrong['where'], 'id' => $wrong['id'], 'line' => $wrong['line'], 'text' => $wrong['text'] . ': ' . __($wrong['reason'])];
        }
        foreach (Layout::undescribed($document) as [$page, $id]) {
            $found[] = ['kind' => 'part', 'page' => $page, 'id' => $id, 'text' => __('A picture has no description')];
        }

        return $found;
    }

    public static function supportsLayout(string $design): bool
    {
        return isset(self::all()[$design]) && (self::theme($design)['contract'] ?? null) === 1;
    }

    private static function checkLayout(string $design, ?array $document, bool $publish = false, array $known = []): void
    {
        if ($document === null) {
            return;
        }
        require_once base_path('themes/paywarr/data/studio/Documents.php');
        if (!self::supportsLayout($design)) {
            throw new \InvalidArgumentException('Design does not support layouts');
        }
        Layout::validate($document, $design, $publish, $known);
    }

    /** Keeps the draft and returns its revision; null when someone saved another one after $rev. */
    public static function saveDraft(string $design, array $values, ?string $rev, ?array $document = null): ?string
    {
        self::checkLayout($design, $document, false, $document ? self::known($design) : []);
        $values = self::moved($design, $values, $document);

        return self::unchanged($design, $rev, function (Extension $extension) use ($design, $values, $document): string {
            self::writeDraft($extension, $design, $design, $document, ['values' => self::clean($design, $values)], self::draft($design));

            return self::snapshot($design)['revision'];
        });
    }

    /** Apply only the form's edits, when no edited field has a different saved value. */
    public static function mergeDraftFields(array $baseline, array $values, array $current): ?array
    {
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, $baseline) || !array_key_exists($key, $current)) {
                return null;
            }
            if ($value === $baseline[$key]) {
                continue;
            }
            if ($current[$key] !== $baseline[$key] && $current[$key] !== $value) {
                return null;
            }
            $current[$key] = $value;
        }

        return $current;
    }

    /** Both native and named drafts share the same writer and immutable document store. */
    private static function writeDraft(Extension $extension, string $owner, string $parent, ?array $document, array $metadata, ?array $previous): string
    {
        $old = $previous['layout'] ?? null;
        $layout = $document === null ? $old : Documents::store($parent, $document, $owner, true);
        $new = Str::random(32);
        $extension->settings()->updateOrCreate(['key' => "draft_$owner"], ['type' => 'array', 'value' => [
            'layout' => $layout, 'rev' => $new, 'by' => Auth::id(), 'at' => time(),
        ] + $metadata]);
        if ($old && $old !== $layout) {
            DB::table('paywarr_layouts')->where('design', $owner)->where('id', $old)->delete();
        }

        return $new;
    }

    private static function copyOwner(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new \InvalidArgumentException('Invalid theme identifier');
        }

        return 'copy:' . $id;
    }

    public static function copyDraft(string $id): ?array
    {
        $owner = self::copyOwner($id);

        return DB::transaction(function () use ($owner) {
            $row = self::extension()->settings()->where('key', "draft_$owner")->first()?->value;
            if ($row === null) {
                return null;
            }
            if (!is_array($row) || empty($row['layout']) || !self::supportsLayout($row['parent'])) {
                throw new \InvalidArgumentException('Cannot open this theme copy');
            }
            require_once base_path('themes/paywarr/data/studio/Documents.php');

            try {
                $document = Documents::read($row['parent'], $row['layout'], $owner);
            } catch (\InvalidArgumentException) {
                $document = null;
            }

            return ['document' => $document] + $row;
        });
    }

    public static function copies(): array
    {
        $names = [];
        foreach (self::extension()->settings()->where('key', 'like', 'draft_copy:%')->get() as $row) {
            if (preg_match('/^draft_copy:([a-f0-9]{32})$/D', $row->key, $matches) && is_string($row->value['name'] ?? null)) {
                $names[$matches[1]] = $row->value['name'];
            }
        }

        return $names;
    }

    public static function saveCopy(string $id, string $name, array $document, ?string $rev, array $overrides = [], ?string $from = null): ?string
    {
        $owner = self::copyOwner($id);
        $parent = $document['parent'] ?? null;
        $name = trim($name);
        if (!is_string($parent) || $name === '' || mb_strlen($name) > 80 || preg_match('/[[:cntrl:]]/u', $name)) {
            throw new \InvalidArgumentException('Choose a theme name of 1 to 80 characters');
        }
        $before = self::copyDraft($id)['document'] ?? null;
        $source = $from !== null && $from !== $parent ? self::snapshot($from)['layout'] : null;
        self::checkLayout($parent, $document, false, self::supportsLayout($parent) ? self::known($parent, $before, $source) : []);

        return self::locked(function (Extension $extension) use ($owner, $parent, $document, $rev, $name, $overrides) {
            $previous = $extension->settings()->where('key', "draft_$owner")->first()?->value;
            if ($previous !== null && (!is_array($previous) || $rev === null || ($previous['rev'] ?? null) !== $rev)) {
                return null;
            }
            if ($previous === null && $rev !== null) {
                return null;
            }

            $overrides = $previous['overrides'] ?? $overrides;

            return self::writeDraft($extension, $owner, $parent, $document, compact('parent', 'name', 'overrides'), $previous);
        });
    }

    public static function deleteCopy(string $id, ?string $rev): bool
    {
        $owner = self::copyOwner($id);

        return (bool) self::locked(function (Extension $extension) use ($owner, $rev) {
            $row = $extension->settings()->where('key', "draft_$owner")->first();
            if ($row === null || $rev === null || ($row->value['rev'] ?? null) !== $rev) {
                return false;
            }
            DB::table('paywarr_layouts')->where('design', $owner)->delete();
            $row->delete();

            return true;
        });
    }

    /** What a copy would publish: the design's own values under the ones the copy was made with. */
    public static function copyValues(array $copy): array
    {
        return self::clean($copy['parent'], ($copy['overrides'] ?? []) + self::published($copy['parent']));
    }

    /**
     * Puts a copy on the design it stands on, and that design on the shop. The design's own draft stays, and what it had is its version before this one.
     */
    public static function publishCopy(string $id, ?string $rev, string $note = ''): bool
    {
        $copy = self::copyDraft($id);
        if ($copy === null || $copy['document'] === null || $rev === null || $copy['rev'] !== $rev) {
            return false;
        }

        return self::publish($copy['parent'], self::copyValues($copy), self::snapshot($copy['parent'])['revision'], true, $note === '' ? $copy['name'] : $copy['name'] . ': ' . $note, $copy['document'], true, $copy['document']);
    }

    public static function discardDraft(string $design, ?string $rev): bool
    {
        return (bool) self::unchanged($design, $rev, function (Extension $extension) use ($design) {
            self::clearDraft($extension, $design);

            return true;
        });
    }

    private static function clearDraft(Extension $extension, string $design): void
    {
        $id = self::draft($design)['layout'] ?? null;
        if ($id) {
            DB::table('paywarr_layouts')->where('design', $design)->where('id', $id)->delete();
        }
        $extension->settings()->where('key', "draft_$design")->delete();
    }

    /** Puts the values in Paymenter's settings, as its own Settings page does, keeps them as a version and removes the draft. */
    public static function publish(string $design, array $values, ?string $rev, bool $activate = false, string $note = '', ?array $document = null, bool $keepDraft = false, ?array $stored = null): bool
    {
        // Never the document itself: it would vouch for what it brings. $stored is one that was checked when it was saved.
        self::checkLayout($design, $document, true, $document ? self::known($design, $stored) : []);
        $values = self::clean($design, self::moved($design, $values, $document));

        return (bool) self::unchanged($design, $rev, function (Extension $extension) use ($design, $values, $activate, $note, $document, $keepDraft): bool {
            if ($document === null && !empty(self::draft($design)['layout'])) {
                return false;
            }
            $pointer = self::pointer($design, 'studio_layout');
            $old = (int) $pointer?->value;
            $next = $old;
            if ($document !== null && $document !== self::readable($design, $old)) {
                $next = Documents::store($design, $document, null, true);
                self::put(self::pointer($design, 'studio_previous'), "theme_{$design}_studio_previous", (string) $old, 'string');
                self::put($pointer, "theme_{$design}_studio_layout", (string) $next, 'string');
            }
            $rows = self::rows($design);
            $now = self::published($design);
            $keys = self::keys($design);
            foreach (self::fields($design) as $name => $field) {
                if ($values[$name] !== $now[$name]) {
                    self::put($rows[$keys[$name]] ?? null, $keys[$name], $values[$name], $field['database_type'] ?? (is_array($values[$name]) ? 'array' : 'string'));
                }
            }
            if ($activate) {
                self::put(Setting::whereNull('settingable_type')->where('key', 'theme')->first(), 'theme', $design, 'string');
            }
            if ($values !== $now || $old !== $next) {
                if (!self::versions($design)) {
                    // The first time there is nothing to go back to yet: keep what the shop had.
                    self::keep($extension, $design, 0, $now, '', $old);
                }
                self::keep($extension, $design, time(), $values, $note, $next);
            }
            if (isset($document['season']) && ($season = self::season()) && isset($season['choices'][$document['season']]) && $season['now'] !== $document['season']) {
                PaywarrSeasons::save(self::seasons(), ['effect' => $document['season']]);
            }
            if (!$keepDraft) {
                self::clearDraft($extension, $design);
            }
            self::prune($design);

            return true;
        });
    }

    /** The published versions, newest first; "at" is 0 for what the shop had before the first one. @return array<string, array{values: array<string, mixed>, layout?: int, at: int, by: ?int, note: string}> */
    public static function versions(string $design): array
    {
        $versions = [];
        foreach (self::extension()->settings()->where('key', 'like', "version:$design:%")->orderByDesc('key')->get() as $row) {
            if (is_array($row->value)) {
                $versions[substr($row->key, strlen("version:$design:"))] = $row->value;
            }
        }

        return $versions;
    }

    /** An earlier version's values, for the fields the design has now. @return array<string, mixed>|null */
    public static function version(string $design, string $number): ?array
    {
        $version = self::versions($design)[$number] ?? null;

        return $version ? self::clean($design, $version['values'] ?? []) : null;
    }

    /** The pages of a version; one from before Studio has none of its own. */
    public static function versionLayout(string $design, array $version): ?array
    {
        return self::readable($design, (int) ($version['layout'] ?? 0));
    }

    private static function keep(Extension $extension, string $design, int $at, array $values, string $note, int $layout): void
    {
        $last = (int) array_key_first(self::versions($design));
        $extension->settings()->create(['key' => sprintf('version:%s:%06d', $design, $last + 1), 'type' => 'array', 'value' => [
            'layout' => $layout, 'values' => $values, 'at' => $at, 'by' => $at ? Auth::id() : null, 'note' => Str::limit(trim($note), 120, ''),
        ]]);
        foreach (array_slice(array_keys(self::versions($design)), self::VERSIONS) as $old) {
            $extension->settings()->where('key', "version:$design:$old")->delete();
        }
    }

    /** Published documents no version, pointer or draft names any more. */
    private static function prune(string $design): void
    {
        $used = array_column(self::versions($design), 'layout');
        array_push($used, self::draft($design)['layout'] ?? 0, (int) self::pointer($design, 'studio_layout')?->value, (int) self::pointer($design, 'studio_previous')?->value);
        DB::table('paywarr_layouts')->where('design', $design)->whereNotIn('id', array_filter($used))->delete();
    }

    /** The design's values as a file for another shop. Pictures are files of this shop, so they stay here. */
    public static function export(string $design, array $values, ?array $document = null, string $name = ''): string
    {
        $pictures = array_filter(self::fields($design), fn (array $field) => $field['type'] === 'file');

        return (string) json_encode(['paywarr-theme' => 1, 'design' => $design, 'values' => array_diff_key(self::clean($design, $values), $pictures)] + ($document ? ['name' => $name, 'document' => $document] : []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The values in such a file that this design has a field for; null when it is not one. @return array<string, mixed>|null */
    public static function import(string $design, string $file): ?array
    {
        $read = json_decode($file, true, 32);
        if (!is_array($read) || ($read['paywarr-theme'] ?? null) !== 1 || !is_array($read['values'] ?? null)) {
            return null;
        }
        $fields = array_filter(self::fields($design), fn (array $field) => $field['type'] !== 'file');

        return array_intersect_key($read['values'], $fields);
    }

    /** A whole theme from such a file. @return array{parent: string, name: string, document: array<string, mixed>, overrides: array<string, mixed>}|null */
    public static function importTheme(string $file): ?array
    {
        $read = strlen($file) <= 1000000 ? json_decode($file, true, 40) : null;
        $design = $read['design'] ?? null;
        if (!is_array($read) || !is_string($design) || !is_array($read['document'] ?? null) || !self::supportsLayout($design) || ($values = self::import($design, $file)) === null) {
            return null;
        }
        // Nothing from another shop is taken on trust: parts this shop has no extension for are refused by name.
        self::checkLayout($design, $read['document']);
        $name = trim((string) preg_replace('/[[:cntrl:]]+/u', ' ', is_string($read['name'] ?? null) ? $read['name'] : ''));

        return ['parent' => $design, 'name' => Str::limit($name ?: __('Imported theme'), 80, ''), 'document' => $read['document'],
            'overrides' => array_intersect_key(self::clean($design, $values), $values)];
    }

    private static function put(?Setting $row, string $key, mixed $value, string $type): void
    {
        $row ??= new Setting(['key' => $key, 'settingable_type' => null, 'encrypted' => false]);
        $row->fill(['type' => $type, 'value' => $value])->save();
    }

    /** Runs $then with this extension's row locked, when the draft is still the one with revision $rev. */
    private static function unchanged(string $design, ?string $rev, callable $then): mixed
    {
        return self::locked(function (Extension $extension) use ($design, $rev, $then) {
            if ($rev === null || self::snapshot($design)['revision'] !== $rev) {
                return null;
            }
            $result = $then($extension);
            if ($result !== true) {
                return $result;
            }
            // Retain a unique baseline when publication or discard removes the draft.
            $extension->settings()->updateOrCreate(['key' => "generation_$design"], [
                'type' => 'string', 'value' => Str::random(32),
            ]);

            DB::afterCommit(static fn () => \Illuminate\Support\Facades\Cache::forget('settings'));

            return true;
        });
    }

    private static function locked(callable $then): mixed
    {
        return DB::transaction(function () use ($then) {
            // Write first: SQLite refuses a transaction that has read and then writes after someone else did.
            Extension::where('extension', 'PaywarrThemeStudio')->where('type', 'other')->touch();

            return $then(self::extension());
        }, 3);
    }

    private static function extension(): Extension
    {
        return Extension::where('extension', 'PaywarrThemeStudio')->where('type', 'other')->firstOrFail();
    }

    /** @return array<string, string> field name => Paymenter's setting */
    private static function keys(string $design): array
    {
        $names = array_keys(self::fields($design));

        return array_combine($names, array_map(fn (string $name) => "theme_{$design}_$name", $names));
    }

    /** @return \Illuminate\Support\Collection<string, Setting> */
    private static function rows(string $design)
    {
        return Setting::whereNull('settingable_type')->whereIn('key', array_values(self::keys($design)))->get()->keyBy('key');
    }

    /** A colour as Paymenter's colour field writes it; null when it is not one. */
    private static function color(mixed $value, string $mode = 'hsl'): ?string
    {
        try {
            return preg_replace('/,\s*/', ', ', (string) Factory::fromString(trim((string) $value))->{'to' . ucfirst($mode)}());
        } catch (Throwable) {
            return null;
        }
    }
}
