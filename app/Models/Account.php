<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Staudenmeir\EloquentHasManyDeep\HasRelationships;

class Account extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    use HasApiTokens;
    use HasFactory;
    use HasRelationships;
    use MustVerifyEmailTrait;
    use Notifiable;
    use Traits\HasSqid;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'socialite_provider',
        'socialite_provider_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Account $account) {
            $account->projects()
                ->wherePivot('role', Role::OWNER)
                ->get()
                ->each->forceDelete();

            $account->projects()->detach();
            $account->invitations()->delete();
            $account->revisions()->update(['account_id' => null]);
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public static function findByEmail(string $email)
    {
        return static::firstWhere('email', $email);
    }

    public static function findBySocial(string $provider, string $provider_id)
    {
        return static::firstWhere([
            'socialite_provider' => $provider,
            'socialite_provider_id' => $provider_id,
        ]);
    }

    public function hasVerifiedEmail(): bool
    {
        if (!config('spectacular.verification')) {
            return true;
        }

        return $this->email_verified_at !== null;
    }

    public function sendEmailVerificationNotification(): void
    {
        if (!config('spectacular.verification')) {
            return;
        }

        $this->notify(new VerifyEmail());
    }

    public function getAuthIdentifierName()
    {
        return 'sqid';
    }

    /* Relations */

    public function invitations()
    {
        return $this->hasMany(Invitation::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function projects()
    {
        return $this->belongsToMany(Project::class, 'participants')
            ->where(
                fn($query) => $query
                ->where('participants.role', '!=', Role::FOLLOWER)
                ->orWhere->isPublic(),
            )
            ->withPivot('role')
            ->withTimestamps();
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(Revision::class);
    }

    /* Helpers */

    public function canView(Model $model, ?string $via = null)
    {
        if ($this->canCollaborate($model, $via)) {
            return true;
        }

        if ($model instanceof Project) {
            return !$model->trashed() && $model->slug !== null;
        }

        if (!in_array($via, [
            'actors',
            'features',
            'features.requirements',
            'features.requirements.assignments',
            'features.requirements.criteria',
            'features.requirements.unknowns'])
        ) {
            return false;
        }

        return Project::query()
            ->isPublic()
            ->whereRelation($via, $model->getQualifiedKeyName(), $model->id)
            ->exists();
    }

    public function canCollaborate(Model $model, ?string $via = null)
    {
        if ($model instanceof Project) {
            return $model->participants()->forAccount($this)->collaborators()->exists();
        }

        if ($via === null) {
            throw new InvalidArgumentException();
        }

        return $this->projects()
            ->wherePivotIn('role', Role::COLLABORATORS)
            ->whereRelation($via, $model->getQualifiedKeyName(), $model->id)
            ->exists();
    }

    public function canEdit(Model $model, ?string $via = null)
    {
        if ($model instanceof Project) {
            if ($model->isArchived()) {
                return false;
            }

            return $model->participants()->forAccount($this)
                ->whereIn('role', [Role::EDITOR, Role::OWNER])
                ->exists();
        }

        if ($via === null) {
            throw new InvalidArgumentException();
        }

        return $this->projects()
            ->whereNull('projects.archived_at')
            ->wherePivotIn('role', [Role::EDITOR, Role::OWNER])
            ->whereRelation($via, $model->getQualifiedKeyName(), $model->id)
            ->exists();
    }

    public function owns(Model $model, ?string $via = null)
    {
        if ($model instanceof Project) {
            return $model->participants()->forAccount($this)->owners()->exists();
        }

        if ($via === null) {
            throw new InvalidArgumentException();
        }

        return $this->projects()
            ->wherePivot('role', Role::OWNER)
            ->whereRelation($via, $model->getQualifiedKeyName(), $model->id)
            ->exists();
    }
}
