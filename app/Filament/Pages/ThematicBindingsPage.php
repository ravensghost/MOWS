<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Events\SiteBuilderStructureChanged;
use App\Models\ThematicBinding;
use App\Services\ThematicBindingCssParser;
use App\Services\ThematicBindingService;
use BackedEnum;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;

/**
 * Browser-based Skin & Thematic Bindings editor: switch active global skin,
 * edit --theme-* tokens (auto-building theme.css via ThematicBindingService),
 * toggle per-skin header visibility booleans, and edit Custom Skin CSS via
 * Filament's native CodeEditor.
 *
 * @property Schema $form
 */
final class ThematicBindingsPage extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-swatch';

    protected static ?int $navigationSort = 70;

    protected string $view = 'filament.pages.thematic-bindings-page';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('manage_thematic_bindings') || $user->can('manage_themes'));
    }

    public static function getNavigationGroup(): string
    {
        return __('admin.nav.site_builder');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.pages.thematic_bindings.nav_label');
    }

    public function getTitle(): string
    {
        return __('admin.pages.thematic_bindings.title');
    }

    public function mount(ThematicBindingService $service, ThematicBindingCssParser $parser): void
    {
        $activeSkin = ThematicBinding::where('is_global_default', true)->first()
            ?? ThematicBinding::first();

        $this->loadSkin($activeSkin?->id, $service, $parser);
    }

    public function form(Schema $schema): Schema
    {
        $isDemo = filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN);

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.sections.active_skin'))
                    ->columns(2)
                    ->schema([
                        Select::make('skin_id')
                            ->label(__('admin.fields.skin'))
                            ->options(static fn (): array => ThematicBinding::query()
                                ->orderBy('binding_title')
                                ->pluck('binding_title', 'id')
                                ->all())
                            ->live()
                            ->afterStateUpdated(function (?string $state): void {
                                $this->loadSkin(
                                    $state !== null ? (int) $state : null,
                                    app(ThematicBindingService::class),
                                    app(ThematicBindingCssParser::class),
                                );
                            })
                            ->required(),

                        Toggle::make('make_global_default')
                            ->label(__('admin.fields.make_global_default'))
                            ->disabled($isDemo),
                    ]),

                Section::make(__('admin.sections.header_visibility'))
                    ->columns(3)
                    ->schema([
                        Toggle::make('header_show_banner')
                            ->label(__('admin.fields.header_show_banner'))
                            ->disabled($isDemo),

                        Toggle::make('header_show_logo')
                            ->label(__('admin.fields.header_show_logo'))
                            ->disabled($isDemo),

                        Toggle::make('header_show_title')
                            ->label(__('admin.fields.header_show_title'))
                            ->disabled($isDemo),
                    ]),

                Section::make(__('admin.sections.theme_tokens'))
                    ->schema([
                        KeyValue::make('theme_variables')
                            ->label(__('admin.fields.theme_variables'))
                            ->disabled($isDemo),

                        CodeEditor::make('custom_skin_css')
                            ->label(__('admin.fields.custom_skin_css'))
                            ->disabled($isDemo),

                        Textarea::make('custom_head_injection')
                            ->label(__('admin.fields.custom_head_injection'))
                            ->rows(3)
                            ->disabled($isDemo),
                    ]),
            ]);
    }

    public function loadSkin(?int $skinId, ThematicBindingService $service, ThematicBindingCssParser $parser): void
    {
        $skin = $skinId ? ThematicBinding::find($skinId) : null;

        if (! $skin) {
            $this->form->fill([]);

            return;
        }

        $payload = $service->buildEditorPayload($skin);
        $customCss = $parser->extractCustomSkinCss($service->skinCssPath((string) $skin->directory_name));

        $this->form->fill([
            'skin_id' => $skin->id,
            'make_global_default' => (bool) $skin->is_global_default,
            'header_show_banner' => (bool) ($skin->header_show_banner ?? true),
            'header_show_logo' => (bool) ($skin->header_show_logo ?? true),
            'header_show_title' => (bool) ($skin->header_show_title ?? true),
            'theme_variables' => $payload['themeVariables'],
            'custom_skin_css' => $customCss,
            'custom_head_injection' => (string) ($skin->custom_head_injection ?? ''),
        ]);
    }

    public function save(ThematicBindingService $service): void
    {
        $state = $this->form->getState();
        $skin = ThematicBinding::findOrFail((int) $state['skin_id']);

        if (! empty($state['make_global_default']) && ! $skin->is_global_default) {
            $skin = $service->activateSkin($skin);
        }

        $service->saveActiveSkinCss(
            defaultSkin: $skin,
            themeVars: is_array($state['theme_variables'] ?? null) ? $state['theme_variables'] : [],
            customHeadInjection: isset($state['custom_head_injection']) ? (string) $state['custom_head_injection'] : null,
            customSkinCss: isset($state['custom_skin_css']) ? (string) $state['custom_skin_css'] : '',
            headerToggles: [
                'header_show_banner' => (bool) ($state['header_show_banner'] ?? true),
                'header_show_logo' => (bool) ($state['header_show_logo'] ?? true),
                'header_show_title' => (bool) ($state['header_show_title'] ?? true),
            ],
        );

        SiteBuilderStructureChanged::dispatch('thematic_binding', 'updated', $skin->id, null, auth()->user());

        Notification::make()
            ->title(__('admin.notifications.skin_saved'))
            ->success()
            ->send();
    }
}
