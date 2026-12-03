<?php

namespace Modules\User\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Acl\App\Models\Group;
use Modules\Auth\App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Validation\Rule;

class UserController extends Controller
{

public function index(Request $request)
{
    $validated = $request->validate([
        'search' => ['nullable', 'string', 'max:100'],
        'role' => ['nullable', 'string', 'max:100'],
        'employee_type' => ['nullable', 'in:personnel,contractor'],
        'is_active' => ['nullable', 'boolean'],
        'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
    ]);

    $query = User::query()->with('roles');

    if (!empty($validated['search'])) {
        $search = trim($validated['search']);
        $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('mobile', 'like', "%{$search}%")
                ->orWhere('national_code', 'like', "%{$search}%")
                ->orWhere('personnel_code', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
        });
    }

    if (!empty($validated['role'])) {
        $query->whereHas('roles', fn ($q) => $q->where('name', $validated['role']));
    }
    if (!empty($validated['employee_type'])) {
        $query->where('employee_type', $validated['employee_type']);
    }
    if (array_key_exists('is_active', $validated)) {
        $query->where('is_active', filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN));
    }

    $users = $query->orderByDesc('created_at')->paginate($validated['per_page'] ?? 15);
    $users->getCollection()->transform(fn (User $user) => [
        'id' => $user->id,
        'name' => $user->name,
        'mobile' => $user->mobile,
        'national_code' => $user->national_code,
        'personnel_code' => $user->personnel_code,
        'email' => $user->email,
        'employee_type' => $user->employee_type,
        'is_active' => (bool) $user->is_active,
        'has_staff_signature' => (bool) $user->staff_signature_path,
        'created_at' => $user->created_at,
        'post_title' => null,
        'job_title' => null,
        'unit' => null,
        'roles' => $user->roles->map(fn ($role) => ['id' => $role->id, 'name' => $role->name])->values(),
    ]);

    return response()->json($users);
}

    public function store(Request $request)
    {
        $isContractor = $request->input('employee_type') === 'contractor';
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => [
                'required',
                'regex:/^09\d{9}$/',
                Rule::unique('users', 'mobile'),
            ],
            'employee_type' => ['required', 'in:personnel,contractor'],
            'password' => $isContractor
                ? ['nullable', 'string', 'min:6']
                : ['required', 'string', 'min:6'],
            'national_code' => [
                Rule::requiredIf(!$isContractor),
                'nullable',
                'digits:10',
                Rule::unique('users', 'national_code'),
            ],
            'personnel_code' => [
                Rule::requiredIf(!$isContractor),
                'nullable',
                'digits_between:1,20',
                Rule::unique('users', 'personnel_code'),
            ],
            'roles' => ['exclude_if:employee_type,contractor', 'nullable', 'array'],
            'roles.*' => ['exclude_if:employee_type,contractor', 'string', 'exists:roles,name'],
            'is_active' => ['nullable', 'boolean'],
            'group_ids' => ['exclude_if:employee_type,contractor', 'nullable', 'array'],
            'group_ids.*' => ['exclude_if:employee_type,contractor', 'integer', 'exists:groups,id'],
        ]);

        $user = User::create([
            'name'           => $validated['name'],
            'mobile'         => $validated['mobile'],
            'password'       => Hash::make($validated['password'] ?? Str::random(64)),
            'national_code'  => $validated['national_code'] ?? null,
            'personnel_code' => $validated['personnel_code'] ?? null,
            'employee_type'  => $validated['employee_type'],
            'is_active'      => array_key_exists('is_active', $validated)
                ? (bool) $validated['is_active']
                : true,
        ]);
        if ($request->has('group_ids')) {
            $user->groups()->sync(
                collect($validated['group_ids'] ?? [])
                    ->mapWithKeys(fn ($id) => [
                        $id => [
                            'assigned_by' => auth()->id(),
                            'assigned_at' => now(),
                        ]
                    ])
            );
            app(\Modules\Acl\App\Services\GroupSyncService::class)
                ->syncUserRoles($user);
        }


        if ($request->has('roles')) {
            $user->syncRoles($validated['roles'] ?? []);
        }

        return response()->json([
            'message' => 'کاربر با موفقیت ایجاد شد',
            'user'    => $user->load('roles'),
        ], 201);
    }

    // نمایش یک کاربر خاص
    public function show(User $user)
    {
        $user->setAttribute('has_staff_signature', (bool) $user->staff_signature_path);
        $user->makeHidden('staff_signature_path');
        return response()->json($user);
    }

    public function uploadStaffSignature(Request $request, User $user)
    {
        abort_if($user->isContractor(), 422, 'امضای سازمانی فقط برای کارکنان قابل ثبت است.');
        $data = $request->validate([
            'signature' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $path = $data['signature']->store('staff-signatures', 'local');
        if ($user->staff_signature_path) {
            Storage::disk('local')->delete($user->staff_signature_path);
        }
        $user->forceFill(['staff_signature_path' => $path])->save();

        return response()->json(['has_staff_signature' => true]);
    }

    public function deleteStaffSignature(User $user): JsonResponse
    {
        abort_if($user->isContractor(), 422, 'امضای سازمانی فقط برای کارکنان قابل ثبت است.');

        if ($user->staff_signature_path) {
            Storage::disk('local')->delete($user->staff_signature_path);
            $user->forceFill(['staff_signature_path' => null])->save();
        }

        return response()->json(['has_staff_signature' => false]);
    }

    // ویرایش کاربر
    public function update(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);

            $validated = $request->validate([
                'name'           => ['sometimes', 'required', 'string', 'max:255'],
                'mobile'         => [
                    'sometimes',
                    'required',
                    'regex:/^09\d{9}$/',
                    Rule::unique('users', 'mobile')->ignore($user->id),
                ],
                'password'       => ['nullable', 'string', 'min:6'],
                'national_code'  => [
                    'nullable',
                    'digits:10',
                    Rule::unique('users', 'national_code')->ignore($user->id),
                ],
                'personnel_code' => [
                    'nullable',
                    'digits_between:1,20',
                    Rule::unique('users', 'personnel_code')->ignore($user->id),
                ],
                'roles'          => [$user->isContractor() ? 'exclude' : 'nullable', 'array'],
                'roles.*'        => ['string', 'exists:roles,name'],
                'group_ids'      => [$user->isContractor() ? 'exclude' : 'nullable', 'array'],
                'group_ids.*'    => ['integer', 'exists:groups,id'],
                'is_active'      => ['nullable', 'boolean'],
            ]);

            /**
             * فقط فیلدهایی که ارسال شده‌اند آپدیت شوند
             */
            $dataToUpdate = collect($validated)
                ->only([
                    'name',
                    'mobile',
                    'national_code',
                    'personnel_code',
                ])
                ->toArray();
            if ($request->has('group_ids')) {
                $user->groups()->sync(
                    collect($validated['group_ids'] ?? [])
                        ->mapWithKeys(fn ($id) => [
                            $id => [
                                'assigned_by' => auth()->id(),
                                'assigned_at' => now(),
                            ]
                        ])
                );
                app(\Modules\Acl\App\Services\GroupSyncService::class)
                    ->syncUserRoles($user);
            }

            if (!empty($validated['password'])) {
                $dataToUpdate['password'] = Hash::make($validated['password']);
            }

            /**
             * مدیریت وضعیت فعال/غیرفعال
             */
            if (array_key_exists('is_active', $validated)) {
                $newStatus = (bool) $validated['is_active'];

                // کاربر نباید بتواند خودش را غیرفعال کند
                if (
                    $user->id === auth()->id()
                    && !$newStatus
                ) {
                    return response()->json([
                        'message' => 'شما نمی‌توانید حساب کاربری خودتان را غیرفعال کنید',
                    ], 403);
                }

                $dataToUpdate['is_active'] = $newStatus;
            }

            $user->update($dataToUpdate);

            if ($user->isContractor()) {
                $user->syncRoles([]);
                $user->groups()->detach();
            }

            /**
             * فقط زمانی نقش‌ها را sync کن که فیلد roles ارسال شده باشد
             */
            if ($request->has('roles')) {
                $user->syncRoles($validated['roles'] ?? []);
            }

            /**
             * اگر کاربر غیرفعال شد، توکن‌های او حذف شود
             */
            if (isset($dataToUpdate['is_active']) && !$dataToUpdate['is_active']) {
                $user->tokens()->delete();
            }

            return response()->json([
                'message' => 'کاربر با موفقیت ویرایش شد',
                'user'    => $user->fresh()->load('roles'),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'خطای اعتبارسنجی',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // حذف کاربر
    public function destroy($id)
    {
        $user = User::findOrFail($id);
        $user->delete();
        return response()->json(['message' => 'کاربر با موفقیت حذف شد'],200);
    }



    /**
     * دریافت لیست کاربران قابل انتخاب برای گروه‌ها
     * با قابلیت فیلتر بر اساس سمت، واحد و جستجوی عمومی
     */
    public function selectable(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'exclude_group' => ['nullable', 'integer', 'exists:groups,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = User::query()
            ->where('is_active', true)
            ->where('employee_type', '!=', 'contractor');

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('national_code', 'like', "%{$search}%")
                    ->orWhere('personnel_code', 'like', "%{$search}%");
            });
        }
        if (!empty($validated['exclude_group'])) {
            $query->whereDoesntHave('groups', fn ($q) => $q->where('groups.id', $validated['exclude_group']));
        }

        $users = $query->orderBy('name')->paginate($validated['per_page'] ?? 100);
        $users->getCollection()->transform(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'mobile' => $user->mobile,
            'personnel_code' => $user->personnel_code,
            'post_title' => null,
            'job_title' => null,
            'unit_id' => null,
            'unit_title' => null,
            'display_label' => sprintf('%s ? %s', $user->name, $user->mobile),
        ]);

        return response()->json($users);
    }

    public function positions(): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function users(Group $group): JsonResponse
    {
        $users = $group->users()
            ->get(['users.*'])
            ->map(function ($u) {
                return [
                    'id'             => $u->id,
                    'name'           => $u->name,
                    'mobile'         => $u->mobile,
                    'personnel_code' => $u->personnel_code,
                    'post_title'     => null,
                    'job_title'      => null,
                    'unit_title'     => null,
                    'is_active'      => (bool) $u->is_active,
                    'assigned_at'    => $u->pivot->assigned_at,
                    'assigned_by'    => $u->pivot->assigned_by,
                ];
            });

        return response()->json(['data' => $users]);
    }


    // در فایل UserController.php

    public function search(Request $request): JsonResponse
    {
        $query = User::query()->where('is_active', true);

        if ($request->filled('q')) {
            $search = trim($request->input('q'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('personnel_code', 'like', "%{$search}%")
                    ->orWhere('national_code', 'like', "%{$search}%");
            });
        }

        $users = $query->select('id', 'name', 'mobile', 'personnel_code', 'national_code')
            ->limit(20)
            ->get();

        return response()->json(['data' => $users]);
    }

}
