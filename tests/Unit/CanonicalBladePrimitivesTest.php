<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests for canonical Blade UI primitives
 * (<x-table> row action slots and <x-tab> horizontal sub-tab rows).
 */
class CanonicalBladePrimitivesTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function canonical_table_row_action_slot_and_horizontal_sub_tab_render_primitives(): void
    {
        $tableHtml = Blade::render(<<<'BLADE'
            <x-table type="admin" :headers="['Parameter', 'Actions']">
                <x-table type="row">
                    <td>Chronicle Setting</td>
                    <x-slot:actions>
                        <x-button type="button" size="sm">Modify</x-button>
                    </x-slot:actions>
                </x-table>
            </x-table>
        BLADE);

        $this->assertStringContainsString('data-table', $tableHtml);
        $this->assertStringContainsString('row-actions', $tableHtml);
        $this->assertStringContainsString('Chronicle Setting', $tableHtml);
        $this->assertStringContainsString('Modify', $tableHtml);

        $subTabHtml = Blade::render(<<<'BLADE'
            <x-tab type="sub" layout="row">
                <span>Site Governance</span>
                <span>L-S-V 2-1-2</span>
            </x-tab>
        BLADE);

        $this->assertStringContainsString('bg-panel-sub', $subTabHtml);
        $this->assertStringContainsString('bar-between', $subTabHtml);
        $this->assertStringContainsString('Site Governance', $subTabHtml);
        $this->assertStringContainsString('L-S-V 2-1-2', $subTabHtml);
    }
}
