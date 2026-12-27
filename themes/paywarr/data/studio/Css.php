<?php

namespace Paywarr\Studio;

/**
 * The owner's own CSS, for a small set of targets and properties. It is read into parts, each part is checked, and the CSS is written
 * again from what passed: nothing else of the text survives. A refused line is left out, told about, and stops publishing.
 */
final class Css
{
    public const MAX = 8000;

    /** What can be styled => in words, for the editor's list. */
    public const TARGETS = [':part' => 'The part itself', '.card' => 'Cards', '.heading' => 'Headings', '.text' => 'Text', '.button' => 'Main buttons', '.picture' => 'Pictures'];

    public const STATES = [':hover', ':focus-visible'];

    private const NAMED = 'white|black|gray|silver|red|maroon|orange|gold|yellow|olive|lime|green|teal|cyan|blue|navy|purple|magenta|pink|brown|beige|ivory';

    /** property => what its value is made of */
    public const PROPERTIES = [
        'color' => 'solid', 'background' => 'ground', 'background-color' => 'color',
        'border' => 'line', 'border-top' => 'line', 'border-right' => 'line', 'border-bottom' => 'line', 'border-left' => 'line', 'border-color' => 'color', 'border-width' => 'lengths', 'border-style' => 'none|solid|dashed|dotted|double',
        'border-radius' => 'lengths', 'box-shadow' => 'shadow', 'text-shadow' => 'shadow', 'outline' => 'line',
        'padding' => 'lengths', 'padding-top' => 'length', 'padding-right' => 'length', 'padding-bottom' => 'length', 'padding-left' => 'length',
        'margin' => 'lengths', 'margin-top' => 'length', 'margin-bottom' => 'length', 'gap' => 'lengths',
        'font-size' => 'type', 'font-weight' => '[1-9]00|normal|bold', 'font-style' => 'normal|italic', 'line-height' => '(?:1(?:\.\d{1,2})?|2(?:\.\d{1,2})?)', 'letter-spacing' => '-?0?\.\d{1,3}em|0|[0-4]px',
        'text-align' => 'left|right|center|start|end|justify', 'text-transform' => 'none|uppercase|lowercase|capitalize', 'text-decoration' => 'none|underline',
    ];

    /** @param array<string, string> $parts the design's selectors @return array{css: string, problems: array<int, array{line: int, text: string, reason: string}>} */
    public static function compile(string $text, string $scope, array $parts, bool $part = false): array
    {
        $css = '';
        $problems = [];
        if (trim($text) === '') {
            return compact('css', 'problems');
        }
        if (strlen($text) > self::MAX || !mb_check_encoding($text, 'UTF-8')) {
            return ['css' => '', 'problems' => [['line' => 1, 'text' => '', 'reason' => 'This is longer than 8,000 characters']]];
        }
        // Comments become spaces, so the lines keep their numbers.
        $text = preg_replace_callback('~/\*.*?\*/~s', fn (array $m): string => preg_replace('/[^\n]/', ' ', $m[0]), $text);
        $line = fn (int $at): int => substr_count($text, "\n", 0, $at) + 1;
        $refuse = function (int $at, string $what, string $reason) use (&$problems, $line): void {
            $problems[] = ['line' => $line($at), 'text' => mb_strimwidth(trim($what), 0, 80, '…'), 'reason' => $reason];
        };
        $at = 0;
        $end = strlen($text);
        while ($at < $end) {
            $at += strspn($text, " \t\r\n", $at);
            if ($at >= $end) {
                break;
            }
            $open = strpos($text, '{', $at);
            if ($text[$at] === '@') {
                $refuse($at, strtok(substr($text, $at), "\n{"), 'Rules that start with @ are not allowed. Values for one screen are set under Design');
                // Past the whole block, however deep it goes.
                for ($depth = 0, $i = $at; $i < $end; $i++) {
                    if ($text[$i] === ';' && $depth === 0) {
                        break;
                    }
                    $depth += ['{' => 1, '}' => -1][$text[$i]] ?? 0;
                    if ($text[$i] === '}' && $depth <= 0) {
                        break;
                    }
                }
                $at = $i + 1;

                continue;
            }
            $close = $open === false ? false : strpos($text, '}', $open);
            if ($open === false || $close === false) {
                $refuse($at, substr($text, $at, 80), 'A { or } is missing');

                break;
            }
            $selectors = self::selectors(substr($text, $at, $open - $at), $scope, $parts, $part);
            if ($selectors === null) {
                $refuse($at, substr($text, $at, $open - $at), 'Only these can be styled: ' . implode(', ', array_keys(self::TARGETS)));
            }
            $rules = '';
            $from = $open + 1;
            foreach (explode(';', substr($text, $from, $close - $from)) as $declaration) {
                $start = $from + strspn($declaration, " \t\r\n");
                $from += strlen($declaration) + 1;
                if (trim($declaration) === '') {
                    continue;
                }
                [$property, $value] = array_map('trim', array_pad(explode(':', $declaration, 2), 2, ''));
                $property = strtolower($property);
                $value = strtolower(preg_replace('/\s+/', ' ', $value));
                if (!isset(self::PROPERTIES[$property])) {
                    $refuse($start, $declaration, 'This property cannot be changed here');
                } elseif (!self::allowed(self::PROPERTIES[$property], $value)) {
                    $refuse($start, $declaration, str_contains($value, 'url(') ? 'Addresses are not allowed in CSS. Use the Image part' : (str_contains($value, '!') ? '!important is not needed: your rules already come last' : 'This value is not understood, or is outside what is allowed'));
                } else {
                    $rules .= " $property: $value;";
                }
            }
            if ($selectors !== null && $rules !== '') {
                $css .= "$selectors {{$rules} }\n";
            }
            $at = $close + 1;
        }

        return compact('css', 'problems');
    }

    private static function selectors(string $text, string $scope, array $parts, bool $part): ?string
    {
        $native = [
            '.card' => implode(', ', array_filter([$parts['card'] ?? '', '.pw-studio-card'])),
            '.button' => implode(', ', array_filter([$parts['button'] ?? '', '.pw-studio-button'])),
            '.heading' => 'h1, h2, h3', '.text' => 'p', '.picture' => 'img',
        ];
        $found = [];
        foreach (explode(',', $text) as $one) {
            if (!preg_match('/^(:part|\.card|\.heading|\.text|\.button|\.picture)(:hover|:focus-visible)?$/D', trim($one), $m) || ($m[1] === ':part' && !$part)) {
                return null;
            }
            $found[] = $m[1] === ':part' ? $scope . ($m[2] ?? '') : "$scope :is({$native[$m[1]]})" . ($m[2] ?? '');
        }

        return implode(', ', $found);
    }

    private static function allowed(string $kind, string $value): bool
    {
        // Plain numbers in a function, and nothing a browser would look up or run.
        if ($value === '' || strlen($value) > 300 || preg_match('/[^a-z0-9#%.,()\/ +-]/', $value)) {
            return false;
        }
        $length = '(?:0|\d{1,2}(?:\.\d{1,2})?(?:px|rem|em|%)|1[0-2]\d(?:px|%))';
        $number = '[\d.]{1,6}(?:%|deg)?';
        $hex = '#(?:[0-9a-f]{3}|[0-9a-f]{6})';
        // Text always has a solid colour, so it cannot be made invisible with one word.
        $solid = "(?:$hex|(?:rgb|hsl)\($number(?:[ ,]+$number){2}\)|" . self::NAMED . ')';
        $color = "(?:$solid|#[0-9a-f]{8}|(?:rgb|hsl)a?\($number(?:[ ,]+$number){2} ?[,\/] ?$number\)|transparent|currentcolor)";
        $stop = "$color(?: \d{1,3}%){0,2}";
        $shadow = "(?:inset )?-?$length -?$length(?: $length(?: -?$length)?)? $color";
        $pattern = match ($kind) {
            'solid' => $solid,
            'color' => $color,
            'ground' => "none|$color|linear-gradient\((?:\d{1,3}deg, ?)?$stop(?:, ?$stop){1,5}\)|radial-gradient\((?:circle|ellipse)?(?: at \d{1,3}% \d{1,3}%)?,? ?$stop(?:, ?$stop){1,5}\)",
            'length' => $length,
            'lengths' => "$length(?: $length){0,3}",
            'line' => "none|0|(?:\d|1[0-2])px (?:solid|dashed|dotted|double)(?: $color)?",
            'shadow' => "none|$shadow(?:, ?$shadow){0,3}",
            // Text stays between 12 and 72 pixels.
            'type' => '(?:1[2-9]|[2-6]\d|7[0-2])px|(?:0?\.[89]\d?|0?\.75|[1-3](?:\.\d{1,2})?|4(?:\.[0-5])?)(?:rem|em)|(?:[89]\d|[12]\d\d|300)%',
            default => $kind,
        };

        return preg_match('/^(?:' . $pattern . ')$/D', $value) === 1;
    }
}
