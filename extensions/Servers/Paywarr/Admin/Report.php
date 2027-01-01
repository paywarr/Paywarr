<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use Illuminate\Support\HtmlString;

/** The parts every page with figures is made of: one look, in Paywarr Console and in the classic admin. */
final class Report
{
    /** A view that uses the parts. */
    public static function page(string $file, array $data = []): HtmlString
    {
        return new HtmlString(self::part('style') . view()->file($file, $data)->render());
    }

    /** resources/views/admin/parts: style, chart, tabs, period. */
    public static function part(string $name, array $data = []): HtmlString
    {
        return new HtmlString(view()->file(__DIR__ . "/../resources/views/admin/parts/$name.blade.php", $data)->render());
    }

    /**
     * What a page opens with. Only the figure and how it moved: a reason would be a guess.
     *
     * @return array{0: string, 1: string} the conclusion, and the sentence under it
     */
    public static function conclusion(string $label, string $now, ?int $change, ?string $before, int $days, string $why = '', bool $stands = false): array
    {
        if ($change === null) {
            return [__(':figure: :value', ['figure' => $label, 'value' => $now]), $why];
        }
        $said = match (true) {
            $change > 0 => __(':figure up :change%', ['figure' => $label, 'change' => number_format($change)]),
            $change < 0 => __(':figure down :change%', ['figure' => $label, 'change' => number_format(-$change)]),
            default => __(':figure unchanged', ['figure' => $label]),
        };

        return [$said, $stands ? __(':now now, :before :days days ago.', ['now' => $now, 'before' => $before, 'days' => $days])
            : __(':now in the last :days days, :before in the :days days before.', ['now' => $now, 'before' => $before, 'days' => $days])];
    }
}
