<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use App\Models\Extension;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Color\Contrast;
use Spatie\Color\Factory;
use Throwable;

/**
 * The designs in themes/, the fields of their theme.php, and their values:
 * published in Paymenter's settings ("theme_<design>_<field>", what theme()
 * reads), the draft in this extension's own settings ("draft_<design>").
 */
final class Designs
{
    /** Field types the studio edits; secrets stay in Settings → Theme. */
    private const TYPES = ['select', 'tags', 'text', 'textarea', 'markdown', 'email', 'time', 'number', 'color', 'checkbox', 'file'];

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
        abort_unless(isset(self::all()[$design]), 404);
        $fields = [];
        foreach ((require base_path("themes/$design/theme.php"))['settings'] ?? [] as $field) {
            if (is_array($field) && in_array($field['type'] ?? '', self::TYPES, true)) {
                // A file with a fixed name would replace the published one while it is only in a draft.
                unset($field['file_name']);
                $fields[$field['name']] = $field;
            }
        }

        return $fields;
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
            $clean[$name] = match (true) {
                $field['type'] === 'checkbox' => (bool) $value,
                $field['type'] === 'color' => self::color($value, $field['color_mode'] ?? 'hsl') ?? (string) ($field['default'] ?? ''),
                $field['type'] === 'tags' || ($field['multiple'] ?? false) => array_values(is_string($value) ? (array) json_decode($value, true) : (array) $value),
                // A picture still being uploaded is not a path yet.
                $field['type'] === 'file' => is_string($value) ? $value : '',
                default => (string) $value,
            };
        }

        return $clean;
    }

    /**
     * The color pairs the design lists under "contrast" in its theme.php
     * ([text field, background field, lowest ratio]) that are too close to read.
     *
     * @return array<int, string>
     */
    public static function unreadable(string $design, array $values): array
    {
        $fields = self::fields($design);
        $values = self::clean($design, $values);
        $found = [];
        foreach ((require base_path("themes/$design/theme.php"))['contrast'] ?? [] as [$text, $background, $lowest]) {
            $ratio = Contrast::ratio(Factory::fromString($values[$text]), Factory::fromString($values[$background]));
            if ($ratio < $lowest) {
                $found[] = sprintf('"%s" on "%s" is %.1f:1, and needs %.1f:1', $fields[$text]['label'], $fields[$background]['label'], $ratio, $lowest);
            }
        }

        return $found;
    }

    /** @return array{values: array<string, mixed>, rev: string, by: int, at: int}|null */
    public static function draft(string $design): ?array
    {
        $draft = self::extension()->settings()->where('key', "draft_$design")->first()?->value;

        return is_array($draft) ? ['values' => self::clean($design, $draft['values'] ?? [])] + $draft : null;
    }

    /** Keeps the draft and returns its revision; null when someone saved another one after $rev. */
    public static function saveDraft(string $design, array $values, ?string $rev): ?string
    {
        return self::unchanged($design, $rev, function (Extension $extension) use ($design, $values): string {
            $new = Str::random(12);
            $extension->settings()->updateOrCreate(['key' => "draft_$design"], ['type' => 'array', 'value' => [
                'values' => self::clean($design, $values), 'rev' => $new, 'by' => Auth::id(), 'at' => time(),
            ]]);

            return $new;
        });
    }

    public static function discardDraft(string $design, ?string $rev): bool
    {
        return (bool) self::unchanged($design, $rev, fn (Extension $extension) => $extension->settings()->where('key', "draft_$design")->delete() + 1);
    }

    /** Puts the values in Paymenter's settings, as its own Settings page does, and removes the draft. */
    public static function publish(string $design, array $values, ?string $rev, bool $activate = false): bool
    {
        $values = self::clean($design, $values);

        return (bool) self::unchanged($design, $rev, function (Extension $extension) use ($design, $values, $activate): bool {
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
            $extension->settings()->where('key', "draft_$design")->delete();

            return true;
        });
    }

    private static function put(?Setting $row, string $key, mixed $value, string $type): void
    {
        $row ??= new Setting(['key' => $key, 'settingable_type' => null, 'encrypted' => false]);
        $row->fill(['type' => $type, 'value' => $value])->save();
    }

    /** Runs $then with this extension's row locked, when the draft is still the one with revision $rev. */
    private static function unchanged(string $design, ?string $rev, callable $then): mixed
    {
        return DB::transaction(function () use ($design, $rev, $then) {
            // Write first: SQLite refuses a transaction that has read and then writes after someone else did.
            Extension::where('extension', 'PaywarrThemeStudio')->where('type', 'other')->touch();

            return (self::draft($design)['rev'] ?? null) === $rev ? $then(self::extension()) : null;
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
