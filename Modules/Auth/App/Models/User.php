<?php

namespace Modules\Auth\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Acl\App\Models\Group;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use HasRoles;
    use Notifiable;

    /*
    |--------------------------------------------------------------------------
    | Model Configuration
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'name',
        'mobile',
        'email',
        'password',
        'national_code',
        'personnel_code',
        'otp_code',
        'otp_expires_at',
        'settings',
        'avatar',
        'is_active',
        'employee_type',
        'staff_signature_path',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'otp_code',
        'staff_signature_path',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'otp_expires_at'    => 'datetime',
        'settings'          => 'array',
        'is_active' => 'boolean',
        'employee_type'     => 'string',
    ];


    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    public function is_active(): bool
    {
        return (bool) $this->is_active;
    }

    public function isInactive(): bool
    {
        return !$this->is_active;
    }


    public function isContractor(): bool
    {
        return $this->employee_type === 'contractor';
    }

    public function isPersonnel(): bool
    {
        return !$this->isContractor();
    }

    /**
     * آیا کاربر اجازه ورود به سیستم را دارد؟
     * پیمانکار حتی اگر فعال هم باشد نباید بتواند لاگین کند.
     */
    public function canLogin(): bool
    {
        return (bool) $this->is_active && !$this->isContractor();
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function loginActivities(): HasMany
    {
        return $this->hasMany(LoginActivity::class)
            ->orderByDesc('login_at');
    }

    /**
     * ??????? ???? ??????? ?? ???????? ???? ?????? ???? ??????.
     */
    public function getDashboardProfile(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'personnel_code' => $this->personnel_code,
            'national_code' => $this->national_code,
        ];
    }

    /**
     * دریافت آخرین فعالیت‌های ورود
     */
    public function getRecentLoginActivities(
        int $limit = 10
    ): array {
        return $this->loginActivities()
            ->limit($limit)
            ->get()
            ->map(
                function (LoginActivity $activity): array {
                    return [
                        'id' =>
                            $activity->id,

                        'ip' =>
                            $activity->ip_address,

                        'browser' =>
                            $activity->browser,

                        'os' =>
                            $activity->os,

                        'device_type' =>
                            $activity->device_type,

                        'location' =>
                            $activity->location ?? 'نامشخص',

                        'time' =>
                            $activity->login_at
                                ?->diffForHumans(
                                    null,
                                    true
                                ),

                        'full_time' =>
                            $activity->login_at
                                ?->format(
                                    'Y-m-d H:i:s'
                                ),

                        'is_current' =>
                            (bool) $activity->is_current,
                    ];
                }
            )
            ->toArray();
    }

    /**
     * دریافت نشست‌های فعال
     */
    public function getActiveSessions(): array
    {
        $activities = $this->loginActivities()
            ->limit(10)
            ->get();

        return $activities
            ->map(
                function (
                    LoginActivity $activity
                ): array {
                    return [
                        'id' =>
                            $activity->id,

                        'ip' =>
                            $activity->ip_address
                            ?? 'نامشخص',

                        'browser' =>
                            $activity->browser
                            ?? 'نامشخص',

                        'os' =>
                            $activity->os
                            ?? 'نامشخص',

                        'device_type' =>
                            $activity->device_type
                            ?? 'desktop',

                        'location' =>
                            $activity->location
                            ?? 'نامشخص',

                        'last_used_at' =>
                            $activity->login_at
                                ?->diffForHumans(
                                    null,
                                    true
                                )
                            ?? 'نامشخص',

                        'created_at' =>
                            $activity->created_at
                                ?->format(
                                    'Y-m-d H:i'
                                )
                            ?? 'نامشخص',

                        'is_current' =>
                            (bool) $activity->is_current,
                    ];
                }
            )
            ->toArray();
    }

    /**
     * حذف یک نشست
     */
    public function revokeSession(
        int $activityId
    ): bool {
        $activity = LoginActivity::query()
            ->where('user_id', $this->id)
            ->where('id', $activityId)
            ->first();

        if (!$activity) {
            return false;
        }

        if ($activity->is_current) {
            return false;
        }

        $activity->update([
            'is_current' => false,
        ]);

        return true;
    }

    /**
     * خروج از سایر دستگاه‌ها
     */
    public function revokeAllSessions(): void
    {
        LoginActivity::query()
            ->where('user_id', $this->id)
            ->where('is_current', true)
            ->where(
                'id',
                '!=',
                $this->getCurrentActivityId()
            )
            ->update([
                'is_current' => false,
            ]);
    }

    /**
     * دریافت شناسه فعالیت فعلی
     */
    protected function getCurrentActivityId(): ?int
    {
        return LoginActivity::query()
            ->where('user_id', $this->id)
            ->where('is_current', true)
            ->orderByDesc('login_at')
            ->value('id');
    }





    /*
    |--------------------------------------------------------------------------
    | Groups (ACL)
    |--------------------------------------------------------------------------
    */
    public function getAllRolesCollection(): \Illuminate\Support\Collection
    {
        $roles = \DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', get_class($this))
            ->where('model_has_roles.model_id', $this->id)
            ->get(['roles.id', 'roles.name', 'model_has_roles.source']);

        return $roles->map(function ($r) {
            return [
                'id'     => $r->id,
                'name'   => $r->name,
                'source' => $r->source, // 'direct' یا 'group:X'
            ];
        });
    }



    /*
    |--------------------------------------------------------------------------
    | Groups (ماژول Acl)
    |--------------------------------------------------------------------------
    */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_user')
            ->withPivot(['assigned_by', 'assigned_at', 'note'])
            ->withTimestamps();
    }

    /**
     * دریافت همه نقش‌ها با مشخص شدن منبع (مستقیم یا از گروه)
     */
    public function getAllRolesWithSource(): array
    {
        $rows = \DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', get_class($this))
            ->where('model_has_roles.model_id', $this->id)
            ->get(['roles.id', 'roles.name', 'model_has_roles.source']);

        return $rows->map(fn ($r) => [
            'id'     => $r->id,
            'name'   => $r->name,
            'source' => $r->source, // 'direct' یا 'group:X'
        ])->toArray();
    }



}

