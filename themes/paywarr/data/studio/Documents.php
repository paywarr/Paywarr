<?php

namespace Paywarr\Studio;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

require_once __DIR__ . '/Layout.php';

/** Large payloads stay out of Paymenter's global settings cache and TEXT column. */
final class Documents
{
    public static function read(string $design, ?int $id, ?string $owner = null): array
    {
        if (!$id) {
            return Layout::blank($design);
        }
        $json = DB::table('paywarr_layouts')->where('design', $owner ?? $design)->where('id', $id)->value('document');
        $doc = is_string($json) && strlen($json) <= Layout::MAX_BYTES ? json_decode($json, true, 32) : null;
        if (!is_array($doc)) {
            throw new InvalidArgumentException('Cannot read layout');
        }
        Layout::validate($doc, $design, false, true);

        return $doc;
    }

    /** Called under the Designs write lock. Published documents are never updated in place. */
    public static function store(string $design, array $doc, ?string $owner = null, array|bool|null $known = null): int
    {
        Layout::validate($doc, $design, false, $known);

        return DB::table('paywarr_layouts')->insertGetId([
            'design' => $owner ?? $design,
            'document' => json_encode($doc, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
