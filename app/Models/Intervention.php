<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Role;
use App\Enums\WorkflowState;
use Database\Factories\InterventionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Intervention extends Model
{
    /** @use HasFactory<InterventionFactory> */
    use HasFactory;

    /**
     * Same default as the column, so that a new intervention is not archived before it is read again
     * (the API returns it right after creating it).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_archived' => false,
    ];

    /**
     * Default filters of the main list, in the panel and in the API.
     *
     * @return array{category: ?int, workflow_state: string, is_archived: int, is_assigned_to_private: int}
     */
    public static function defaultListFilters(): array
    {
        return [
            'category' => Category::query()->where('name', Category::DEFAULT_NAME)->value('id'),
            'workflow_state' => WorkflowState::Published->value,
            'is_archived' => 0,
            'is_assigned_to_private' => 0,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Status, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    /**
     * @return BelongsTo<Priority, $this>
     */
    public function priority(): BelongsTo
    {
        return $this->belongsTo(Priority::class);
    }

    /**
     * @return BelongsTo<Domain, $this>
     */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return HasMany<FollowUp, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    /**
     * @return HasOne<FollowUp, $this>
     */
    public function latestFollowUp(): HasOne
    {
        return $this->hasOne(FollowUp::class)->latestOfMany();
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return BelongsToMany<Task, $this>
     */
    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class);
    }

    public function label(): string
    {
        return sprintf('N°%d — %s', $this->id, $this->title);
    }

    public function isCreatedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    protected static function booted(): void
    {
        self::deleting(function (Intervention $intervention): void {
            $intervention->documents()->get()->each(fn (Document $document): ?bool => $document->delete());
        });
    }

    /**
     * Canonical visibility rule: the union of the clauses granted by each role of the user.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $clauses = [];

        if ($user->hasAnyRole(Role::Redacteur, Role::Auteur, Role::Lecteur)) {
            $clauses[] = fn (Builder $q): Builder => $q->where('workflow_state', WorkflowState::Published->value);
        }

        if ($user->hasAnyRole(Role::Redacteur, Role::Auteur, Role::Contributeur)) {
            $clauses[] = fn (Builder $q): Builder => $q->where('user_id', $user->id);
        }

        if ($user->hasRole(Role::Auteur)) {
            $clauses[] = fn (Builder $q): Builder => $q->where('workflow_state', WorkflowState::AuteurChecking->value);
        }

        if ($clauses === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $q) use ($clauses): void {
            foreach ($clauses as $clause) {
                $q->orWhere(fn (Builder $inner): Builder => $clause($inner));
            }
        });
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function notPostponed(Builder $query): void
    {
        $query->where(fn (Builder $q): Builder => $q
            ->where('is_archived', true)
            ->orWhereNull('execution_on')
            ->orWhereDate('execution_on', '<=', today()->toDateString()));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function postponed(Builder $query): void
    {
        $query->where('is_archived', false)
            ->whereDate('execution_on', '>', today()->toDateString());
    }

    /**
     * Interventions waiting for a validation decision by the given user: each role only handles its own step.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function awaitingValidationBy(Builder $query, User $user): void
    {
        $states = [];

        if ($user->hasRole(Role::Auteur)) {
            $states[] = WorkflowState::AuteurChecking->value;
        }

        if ($user->isAdmin()) {
            $states[] = WorkflowState::AdminChecking->value;
        }

        $query->where('is_archived', false)->whereIn('workflow_state', $states);
    }

    protected function casts(): array
    {
        return [
            'workflow_state' => WorkflowState::class,
            'introduced_on' => 'date',
            'reminder_on' => 'date',
            'submitted_on' => 'date',
            'solved_on' => 'date',
            'validated_on' => 'date',
            'execution_on' => 'date',
            'labour_cost' => 'decimal:2',
            'material_cost' => 'decimal:2',
            'is_transmitted' => 'boolean',
            'is_assigned_to_private' => 'boolean',
            'needs_visit' => 'boolean',
            'is_archived' => 'boolean',
        ];
    }
}
