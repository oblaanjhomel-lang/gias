<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'status', 'program_id', 'institute_id', 'email_notifications'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** Matches the column default, so new models have it before a refresh. */
    protected $attributes = [
        'email_notifications' => true,
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'email_notifications' => 'boolean',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * The institute an Institute Dean heads (null for every other role).
     *
     * @return BelongsTo<Institute, $this>
     */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    /**
     * Ids of the programs whose students and records this user works with: null = every
     * program (Admin), a Dean's institute's programs, or the user's own program. An empty
     * list means none.
     *
     * @return list<int>|null
     */
    public function programScope(): ?array
    {
        return match ($this->role) {
            UserRole::Admin => null,
            UserRole::Dean => $this->institute?->programs->modelKeys() ?? [],
            default => $this->program_id !== null ? [(int) $this->program_id] : [],
        };
    }

    public function managesProgram(?int $programId): bool
    {
        $scope = $this->programScope();

        return $scope === null || ($programId !== null && in_array($programId, $scope, true));
    }

    /**
     * @return HasOne<IndustryPartner, $this>
     */
    public function industryPartner(): HasOne
    {
        return $this->hasOne(IndustryPartner::class);
    }

    /**
     * @return HasOne<Student, $this>
     */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * The admin/coordinator who last approved or returned this registration.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
