<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\CategoryResource;
use App\Admin\Resources\ProductResource;
use App\Exceptions\DisplayException;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The order of the shop: which category is in which, and where every product stands. */
final class Shelves
{
    /** A category and everything inside it: none of these can be what it is put into. @return list<int> */
    public static function under(int $id): array
    {
        $under = $next = [$id];
        while ($next !== []) {
            $next = array_values(array_diff(Category::whereIn('parent_id', $next)->pluck('id')->all(), $under));
            array_push($under, ...$next);
        }

        return $under;
    }

    /** @param list<int|string> $order the categories in the new place, as they are to stand */
    public static function moveCategory(Category $category, ?int $into, array $order): void
    {
        abort_unless(CategoryResource::canEdit($category), 403);
        DB::transaction(function () use ($category, $into, $order): void {
            // Paymenter follows the parents upwards until there are none, so a ring would never end.
            if ($into !== null && in_array($into, self::under($category->id), true)) {
                throw new DisplayException('A category cannot be inside itself.');
            }
            abort_unless($into === null || Category::whereKey($into)->exists(), 404);
            $category->update(['parent_id' => $into]);
            self::number(Category::where('parent_id', $into), $order);
        });
    }

    /** @param list<int|string> $order the products of that category, as they are to stand */
    public static function moveProduct(Product $product, int $into, array $order): void
    {
        abort_unless(ProductResource::canEdit($product), 403);
        abort_unless(Category::whereKey($into)->exists(), 404);
        DB::transaction(function () use ($product, $into, $order): void {
            $product->update(['category_id' => $into]);
            self::number(Product::where('category_id', $into), $order);
        });
    }

    /** What the browser does not know of yet stands last. The column ends at 255. */
    private static function number(Builder $all, array $order): void
    {
        $there = (clone $all)->orderBy('sort')->orderBy('id')->pluck('sort', 'id')->all();
        $place = array_flip(array_values(array_intersect(array_map('intval', $order), array_keys($there))));
        $ids = array_keys($there);
        usort($ids, fn (int $a, int $b) => ($place[$a] ?? PHP_INT_MAX) <=> ($place[$b] ?? PHP_INT_MAX));
        foreach ($ids as $i => $id) {
            if ($there[$id] !== min($i + 1, 255)) {
                (clone $all)->whereKey($id)->toBase()->update(['sort' => min($i + 1, 255)]);
            }
        }
    }
}
