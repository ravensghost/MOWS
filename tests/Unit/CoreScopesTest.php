<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Scopes\OrderedScope;
use App\Models\Scopes\PublishedScheduleScope;
use App\Models\Scopes\VisibleScope;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CoreScopesTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    private function makeBookStubModel(): Model
    {
        return new class extends Model
        {
            protected $table = 'books';
        };
    }

    #[Test]
    public function visible_scope_constrains_is_visible_true(): void
    {
        $model = $this->makeBookStubModel();
        $query = $model->newQuery();

        (new VisibleScope)->apply($query, $model);

        $this->assertStringContainsString('`books`.`is_visible` = ?', $query->toSql());
        $this->assertSame([true], $query->getBindings());
    }

    #[Test]
    public function ordered_scope_applies_canonical_sort_order(): void
    {
        $model = $this->makeBookStubModel();
        $query = $model->newQuery();

        (new OrderedScope('book_sort_order', 'desc'))->apply($query, $model);

        $this->assertStringContainsString('order by `books`.`book_sort_order` desc', strtolower($query->toSql()));
    }

    #[Test]
    public function published_schedule_scope_checks_not_null_and_due_timestamp(): void
    {
        $model = $this->makeBookStubModel();
        $query = $model->newQuery();

        (new PublishedScheduleScope('published_at'))->apply($query, $model);

        $sql = strtolower($query->toSql());
        $this->assertStringContainsString('`books`.`published_at` is not null', $sql);
        $this->assertStringContainsString('`books`.`published_at` <= ?', $sql);
        $this->assertCount(1, $query->getBindings());
    }
}
