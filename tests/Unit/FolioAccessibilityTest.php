<?php

namespace Tests\Unit;

use App\Models\Folio;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests for App\Models\Folio::isAccessibleBy().
 */
class FolioAccessibilityTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    /**
     * Build an in-memory User double with configurable ID and Spatie permissions.
     *
     * @param  array<int, string>  $permissions
     */
    private function makeUser(int $id, array $permissions = []): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->id = $id;
        $user->shouldReceive('can')
            ->andReturnUsing(static fn (string $ability): bool => in_array($ability, $permissions, true));

        return $user;
    }

    /**
     * Build an in-memory Folio with optional Volume and Shelf confidentiality flags.
     */
    private function makeFolio(
        string $status = 'published',
        bool $volumeConfidential = false,
        bool $shelfConfidential = false,
        int $authorId = 10,
        ?int $turnUserId = null
    ): Folio {
        $shelf = new Shelf(['is_confidential' => $shelfConfidential]);

        $volume = new Volume(['is_confidential' => $volumeConfidential]);
        $volume->setRelation('shelf', $shelf);

        $folio = new Folio([
            'folio_status' => $status,
            'user_id' => $authorId,
            'turn_user_id' => $turnUserId,
        ]);
        $folio->setRelation('volume', $volume);

        return $folio;
    }

    #[Test]
    public function published_public_folio_is_accessible_to_guests_and_standard_users(): void
    {
        $folio = $this->makeFolio('published', false, false);
        $standardUser = $this->makeUser(42);

        $this->assertTrue($folio->isAccessibleBy(null));
        $this->assertTrue($folio->isAccessibleBy($standardUser));
    }

    #[Test]
    public function published_folio_in_confidential_volume_requires_manage_stories_permission(): void
    {
        $folio = $this->makeFolio('published', true, false);
        $standardUser = $this->makeUser(42);
        $storyManager = $this->makeUser(7, ['manage_stories']);

        $this->assertFalse($folio->isAccessibleBy(null));
        $this->assertFalse($folio->isAccessibleBy($standardUser));
        $this->assertTrue($folio->isAccessibleBy($storyManager));
    }

    #[Test]
    public function published_folio_in_confidential_shelf_requires_manage_stories_permission(): void
    {
        $folio = $this->makeFolio('published', false, true);
        $standardUser = $this->makeUser(42);
        $storyManager = $this->makeUser(7, ['manage_stories']);

        $this->assertFalse($folio->isAccessibleBy(null));
        $this->assertFalse($folio->isAccessibleBy($standardUser));
        $this->assertTrue($folio->isAccessibleBy($storyManager));
    }

    #[Test]
    public function draft_folio_is_never_accessible_to_guests(): void
    {
        $folio = $this->makeFolio('draft');

        $this->assertFalse($folio->isAccessibleBy(null));
    }

    #[Test]
    public function draft_folio_is_accessible_to_staff_with_edit_or_manage_permissions(): void
    {
        $folio = $this->makeFolio('draft', false, false, 10, null);
        $editor = $this->makeUser(20, ['edit_chapter']);
        $manager = $this->makeUser(21, ['manage_stories']);

        $this->assertTrue($folio->isAccessibleBy($editor));
        $this->assertTrue($folio->isAccessibleBy($manager));
    }

    #[Test]
    public function draft_folio_is_accessible_to_primary_author_and_active_turn_holder(): void
    {
        $folio = $this->makeFolio('draft', false, false, 10, 15);
        $author = $this->makeUser(10);
        $turnHolder = $this->makeUser(15);

        $this->assertTrue($folio->isAccessibleBy($author));
        $this->assertTrue($folio->isAccessibleBy($turnHolder));
    }

    #[Test]
    public function draft_folio_allows_participating_co_authors_and_blocks_unrelated_users(): void
    {
        $relation = Mockery::mock(BelongsToMany::class);
        $relation->shouldReceive('whereNotNull')->with('user_id')->andReturnSelf();
        $relation->shouldReceive('pluck')->with('user_id')->andReturn(collect([30, 31]));

        $folio = Mockery::mock(Folio::class)->makePartial();
        $folio->folio_status = 'draft';
        $folio->user_id = 10;
        $folio->turn_user_id = 11;
        $folio->shouldReceive('personae')->andReturn($relation);

        $coAuthor = $this->makeUser(31);
        $unrelatedUser = $this->makeUser(99);

        $this->assertTrue($folio->isAccessibleBy($coAuthor));
        $this->assertFalse($folio->isAccessibleBy($unrelatedUser));
    }
}
