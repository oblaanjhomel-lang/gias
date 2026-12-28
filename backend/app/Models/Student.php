<?php

namespace App\Models;

use App\Enums\DeploymentStatus;
use App\Enums\GeocodeStatus;
use App\Enums\Province;
use Clickbar\Magellan\Data\Geometries\Point;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'student_number', 'year_level', 'contact_number', 'address', 'city', 'province',
    'home_location', 'geocode_status', 'school_year_id',
])]
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    protected $attributes = [
        'geocode_status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year_level' => 'integer',
            'province' => Province::class,
            'home_location' => Point::class,
            'geocode_status' => GeocodeStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The school year the student is enrolled in (set at registration; null for records from
     * before school years were set).
     *
     * @return BelongsTo<SchoolYear, $this>
     */
    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    /**
     * @return HasMany<Deployment, $this>
     */
    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    /**
     * @return HasOne<Deployment, $this>
     */
    public function activeDeployment(): HasOne
    {
        return $this->hasOne(Deployment::class)->where('status', DeploymentStatus::Active);
    }

    /**
     * Skills this student has (pivot level: 1 beginner, 2 intermediate, 3 advanced), set ONLY
     * by their submitted skills assessment.
     *
     * @return BelongsToMany<Skill, $this>
     */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'student_skill')->withPivot(['level', 'assessment_attempt_id']);
    }

    /**
     * Ranked partner choices (student-preference programs), first choice first.
     *
     * @return HasMany<PlacementPreference, $this>
     */
    public function placementPreferences(): HasMany
    {
        return $this->hasMany(PlacementPreference::class)->orderBy('choice');
    }

    /**
     * @return HasMany<AssessmentAttempt, $this>
     */
    public function assessmentAttempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    /**
     * @return HasMany<FaceEnrolment, $this>
     */
    public function faceEnrolments(): HasMany
    {
        return $this->hasMany(FaceEnrolment::class);
    }

    /**
     * The newest enrolment, whatever its status (registration review shows it).
     *
     * @return HasOne<FaceEnrolment, $this>
     */
    public function latestFaceEnrolment(): HasOne
    {
        return $this->hasOne(FaceEnrolment::class)->latestOfMany();
    }
}
