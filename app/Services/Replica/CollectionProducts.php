<?php

namespace App\Services\Replica;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Links products to collections and writes the link changes down.
 *
 * The pivot table has no model of its own, so Eloquent's model events do not
 * see the links being attached or detached. The journal would miss them and a
 * counter would keep a product in the wrong category until the next full pull.
 */
class CollectionProducts
{
    /**
     * Make the collections of a product exactly the given ones, and note what
     * changed in the journal.
     *
     * @param  array<int, int|string>  $collectionIds
     */
    public function sync(Product $product, array $collectionIds, ?Journal $journal = null): void
    {
        $journal ??= app(Journal::class);

        $collectionIds = array_values(array_unique(array_map('intval', $collectionIds)));

        $before = DB::table('collection_product')
            ->where('product_id', $product->id)
            ->get(['id', 'collection_id'])
            ->keyBy(fn ($row) => (int) $row->collection_id);

        $product->collections()->sync($collectionIds);

        $after = DB::table('collection_product')
            ->where('product_id', $product->id)
            ->get(['id', 'collection_id'])
            ->keyBy(fn ($row) => (int) $row->collection_id);

        foreach ($before as $collectionId => $row) {
            if (! $after->has($collectionId)) {
                $journal->recordRow('collection_product', (int) $row->id, 'delete');
            }
        }

        foreach ($after as $collectionId => $row) {
            if (! $before->has($collectionId)) {
                $fresh = DB::table('collection_product')->where('id', $row->id)->first();

                if ($fresh) {
                    $journal->recordRow('collection_product', (int) $row->id, 'upsert', (array) $fresh);
                }
            }
        }
    }
}
