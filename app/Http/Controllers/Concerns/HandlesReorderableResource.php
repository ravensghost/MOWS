<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Shared transactional SortableJS reorder helper for Core Admin controllers.
 */
trait HandlesReorderableResource
{
    /**
     * Persist an ordered list of `{ id, <sortColumn> }` items inside a transaction.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function executeTransactionalReorder(
        Request $request,
        string $modelClass,
        string $sortColumn,
        string $successMessage
    ): JsonResponse {
        $items = (array) $request->input('items', []);

        DB::transaction(static function () use ($items, $modelClass, $sortColumn): void {
            foreach ($items as $index => $item) {
                if (! is_array($item) || ! isset($item['id'])) {
                    continue;
                }

                $sortOrder = isset($item[$sortColumn]) ? (int) $item[$sortColumn] : ($index + 1);

                $modelClass::where('id', (int) $item['id'])->update([
                    $sortColumn => $sortOrder,
                ]);
            }
        });

        return $this->jsonSuccess($successMessage);
    }
}
