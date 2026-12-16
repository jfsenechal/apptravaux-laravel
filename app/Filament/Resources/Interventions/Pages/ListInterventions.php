<?php

declare(strict_types=1);

namespace App\Filament\Resources\Interventions\Pages;

use App\Enums\Role;
use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\Category;
use App\Models\Intervention;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Builder;

final class ListInterventions extends ListRecords
{
    protected static string $resource = InterventionResource::class;

    protected static ?string $title = 'Liste des interventions';

    /**
     * As in the legacy application, each visit starts again from the default filters, whatever the
     * session remembers, unless the filters are given in the URL.
     */
    #[Unexposed]
    public function bootedInteractsWithTable(): void
    {
        $startsFromDefaults = $this->shouldMountInteractsWithTable && blank($this->tableFilters);

        parent::bootedInteractsWithTable();

        if ($startsFromDefaults) {
            $this->applyDefaultFilters();
        }
    }

    #[Unexposed]
    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        $this->applyDefaultFilters();
    }

    /**
     * The main list opens without any tab: the tabs are only shortcuts to the items to handle.
     */
    #[Unexposed]
    public function getDefaultActiveTab(): null
    {
        return null;
    }

    /**
     * Only the main list has default filters: they would hide the pending items in the tabs.
     *
     * @return array{category: ?int, workflow_state: ?string, is_archived: ?int, is_assigned_to_private: ?int}
     */
    #[Unexposed]
    public function getDefaultFilterValues(): array
    {
        if (! $this->isMainList()) {
            return [
                'category' => null,
                'workflow_state' => null,
                'is_archived' => null,
                'is_assigned_to_private' => null,
            ];
        }

        return [
            'category' => Category::query()->where('name', Category::DEFAULT_NAME)->value('id'),
            'workflow_state' => WorkflowState::Published->value,
            'is_archived' => 0,
            'is_assigned_to_private' => 0,
        ];
    }

    /**
     * Same two shortcuts, for the same roles, as the notification bar of the legacy application.
     */
    public function getTabs(): array
    {
        /** @var User $user */
        $user = auth()->user();

        $tabs = [];

        if ($user->hasAnyRole(Role::Admin, Role::Auteur)) {
            $awaitingCount = Intervention::query()->visibleTo($user)->awaitingValidationBy($user)->count();

            $tabs['a_valider'] = Tab::make('À valider')
                ->badge($awaitingCount > 0 ? $awaitingCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->scopes(['awaitingValidationBy' => [$user]]));
        }

        if ($user->hasAnyRole(Role::Admin, Role::Redacteur)) {
            $postponedCount = Intervention::query()->visibleTo($user)->postponed()->count();

            $tabs['reportees'] = Tab::make('Reportées')
                ->badge($postponedCount > 0 ? $postponedCount : null)
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->scopes('postponed'));
        }

        return $tabs;
    }

    #[Unexposed]
    public function isMainList(): bool
    {
        return blank($this->activeTab) || ! array_key_exists($this->activeTab, $this->getCachedTabs());
    }

    protected function modifyQueryWithActiveTab(Builder $query, bool $isResolvingRecord = false): Builder
    {
        if ($this->isMainList()) {
            return ($this->getTableFilterState('with_postponed')['isActive'] ?? false)
                ? $query
                : $query->scopes('notPostponed');
        }

        return parent::modifyQueryWithActiveTab($query, $isResolvingRecord);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    private function applyDefaultFilters(): void
    {
        foreach ($this->getDefaultFilterValues() as $filter => $value) {
            data_set($this->tableFilters, "{$filter}.value", $value);
            data_set($this->tableDeferredFilters, "{$filter}.value", $value);
        }
    }
}
