<?php

namespace Modules\ContractWorkflow\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Auth\App\Models\User;
use Modules\Auth\App\Services\AuthService;
use Modules\ContractWorkflow\App\Models\ContractSite;
use Modules\ContractWorkflow\App\Models\CompanyLetterhead;
use Modules\ContractWorkflow\App\Models\ContractorApplication;
use Modules\ContractWorkflow\App\Models\ContractorApplicationDocument;
use Modules\ContractWorkflow\App\Models\SafetyChecklistItem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContractWorkflowController extends Controller
{
    private const STATUS_LABELS = [
        'draft' => 'پیش‌نویس',
        'submitted' => 'در انتظار بررسی ترانسپورت',
        'transport_returned' => 'برگشت از ترانسپورت',
        'safety_review' => 'در انتظار بررسی ایمنی',
        'safety_returned' => 'نیازمند رفع عدم‌انطباق',
        'ready_for_next_unit' => 'تأیید ایمنی؛ آماده ارجاع',
        'rejected' => 'ردشده',
    ];

    public function sendOtp(Request $request, AuthService $authService)
    {
        $data = $request->validate(['mobile' => ['required', 'regex:/^09\d{9}$/']]);
        $rateKey = 'contractor-otp:'.hash('sha256', $data['mobile'].'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($rateKey, 3)) {
            return response()->json(['message' => 'برای ارسال کد کمی بعد دوباره تلاش کنید.'], 429);
        }
        RateLimiter::hit($rateKey, 600);
        $user = User::where('mobile', $data['mobile'])->first();

        if (!$user || !$user->isContractor()) {
            return response()->json(['message' => 'این شماره به‌عنوان پیمانکار ثبت نشده است.'], 403);
        }
        if (!$user->is_active) {
            return response()->json(['message' => 'حساب پیمانکار غیرفعال است.'], 403);
        }

        $result = $authService->sendOtp($user->mobile);
        if (!($result['sms_sent'] ?? false)) {
            return response()->json(['message' => 'ارسال پیامک انجام نشد. کمی بعد دوباره تلاش کنید.'], 503);
        }

        return response()->json([
            'message' => 'کد ورود ارسال شد.',
            'expires_in' => $result['expires_in'] ?? 300,
        ]);
    }

    public function verifyOtp(Request $request, AuthService $authService)
    {
        $data = $request->validate([
            'mobile' => ['required', 'regex:/^09\d{9}$/'],
            'otp' => ['required', 'string', 'size:5'],
        ]);

        $user = $authService->verifyOtp($data['mobile'], $data['otp']);
        if (!$user->isContractor() || !$user->is_active) {
            return response()->json(['message' => 'ورود پیمانکار برای این حساب مجاز نیست.'], 403);
        }

        $user->forceFill(['otp_code' => null, 'otp_expires_at' => null])->save();
        $token = $user->createToken('contractor-workflow')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->contractorUser($user),
        ]);
    }

    public function contractorMe(Request $request)
    {
        $user = $this->requireContractor($request);
        return response()->json(['user' => $this->contractorUser($user)]);
    }

    public function logoutContractor(Request $request)
    {
        $this->requireContractor($request);
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'خروج انجام شد.']);
    }

    public function mine(Request $request)
    {
        $user = $this->requireContractor($request);
        $application = ContractorApplication::with(['documents', 'site', 'trainings'])
            ->where('user_id', $user->id)->first();

        return response()->json([
            'application' => $application ? $this->applicationData($application) : null,
            'status_labels' => self::STATUS_LABELS,
            'vehicle_types' => $this->vehicleTypes(),
        ]);
    }

    public function saveMine(Request $request)
    {
        $user = $this->requireContractor($request);
        $existing = ContractorApplication::where('user_id', $user->id)->first();
        if ($existing && !in_array($existing->status, ['draft', 'transport_returned'], true)) {
            return response()->json(['message' => 'پرونده در این مرحله قابل ویرایش نیست.'], 409);
        }

        $data = $request->validate([
            'owner_name' => ['required', 'string', 'max:160'],
            'owner_national_code' => ['required', 'regex:/^\d{10}$/'],
            'owner_mobile' => ['required', 'regex:/^09\d{9}$/'],
            'owner_address' => ['nullable', 'string', 'max:500'],
            'is_driver_owner' => ['required', 'boolean'],
            'driver_name' => ['nullable', Rule::requiredIf(fn () => !$request->boolean('is_driver_owner')), 'string', 'max:160'],
            'driver_national_code' => ['nullable', Rule::requiredIf(fn () => !$request->boolean('is_driver_owner')), 'regex:/^\d{10}$/'],
            'driver_mobile' => ['nullable', Rule::requiredIf(fn () => !$request->boolean('is_driver_owner')), 'regex:/^09\d{9}$/'],
            'vehicle_type' => ['required', 'in:sedan,van,truck,bus,minibus,pickup,other'],
            'vehicle_plate' => ['required', 'string', 'max:30'],
            'vehicle_make' => ['required', 'string', 'max:100'],
            'vehicle_model' => ['required', 'string', 'max:100'],
            'vehicle_year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'vehicle_vin' => ['nullable', 'string', 'max:40'],
            'bank_name' => ['required', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_iban' => ['required', 'regex:/^IR\d{24}$/i'],
            'supplemental_insurance_accepted' => ['nullable', 'boolean'],
            'signature' => ['required', 'string', 'max:2000000'],
        ]);

        if ($data['is_driver_owner']) {
            $data['driver_name'] = null;
            $data['driver_national_code'] = null;
            $data['driver_mobile'] = null;
        }

        $signaturePath = $this->storeSignature($data['signature'], 'contractor-signatures');
        unset($data['signature']);
        if (array_key_exists('supplemental_insurance_accepted', $data)) {
            $data['supplemental_insurance_accepted_at'] = $data['supplemental_insurance_accepted'] ? now() : null;
        }
        $data['contractor_signature_path'] = $signaturePath;
        $data['status'] = $existing?->status === 'transport_returned' ? 'transport_returned' : 'draft';

        $user->forceFill([
            'name' => $data['owner_name'],
            'national_code' => $data['owner_national_code'],
        ])->save();
        $application = ContractorApplication::updateOrCreate(['user_id' => $user->id], $data);
        return response()->json(['application' => $this->applicationData($application->load(['documents', 'site', 'trainings']))]);
    }

    public function uploadDocument(Request $request)
    {
        $user = $this->requireContractor($request);
        $application = ContractorApplication::where('user_id', $user->id)->firstOrFail();
        abort_unless(in_array($application->status, ['draft', 'transport_returned', 'safety_returned'], true), 409, 'پرونده در این مرحله قابل ویرایش نیست.');

        $data = $request->validate([
            'type' => ['required', 'in:owner_id,vehicle_card,vehicle_insurance,inspection_certificate,other,power_of_attorney'],
            'file' => ['required', 'file', 'max:10240', $request->input('type') === 'power_of_attorney' ? 'mimes:jpg,jpeg,png' : 'mimes:jpg,jpeg,png,pdf'],
        ]);
        $file = $data['file'];
        $path = $file->store('contractor-documents/'.$application->id, 'local');

        $document = $application->documents()->create([
            'type' => $data['type'],
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
        ]);

        return response()->json(['document' => $this->documentData($document)], 201);
    }

    public function submitMine(Request $request)
    {
        $user = $this->requireContractor($request);
        $application = ContractorApplication::with('documents')->where('user_id', $user->id)->firstOrFail();
        abort_unless(in_array($application->status, ['draft', 'transport_returned'], true), 409, 'پرونده در این مرحله قابل ارجاع نیست.');

        $requiredTypes = ['owner_id', 'vehicle_card', 'vehicle_insurance'];
        $uploadedTypes = $application->documents->pluck('type')->unique()->all();
        $missing = array_values(array_diff($requiredTypes, $uploadedTypes));
        if (!$application->is_driver_owner && !in_array('power_of_attorney', $uploadedTypes, true)) {
            $missing[] = 'power_of_attorney';
        }
        if ($missing) {
            throw ValidationException::withMessages(['documents' => ['مدارک هویتی، کارت خودرو و بیمه خودرو را بارگذاری کنید.']]);
        }

        $application->documents()->update(['review_status' => 'pending', 'review_note' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
        $application->update(['status' => 'submitted', 'transport_note' => null]);

        return response()->json(['application' => $this->applicationData($application->fresh()->load(['documents', 'site', 'trainings']))]);
    }

    public function submitCorrections(Request $request)
    {
        $user = $this->requireContractor($request);
        $application = ContractorApplication::where('user_id', $user->id)->firstOrFail();
        abort_unless($application->status === 'safety_returned', 409, 'پرونده در انتظار رفع عدم‌انطباق نیست.');

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'string', 'max:80'],
            'items.*.repaired' => ['required', 'boolean'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
        ]);
        $checklist = $application->safety_checklist ?? [];
        $submitted = collect($data['items'])->keyBy('id');
        $unresolved = false;

        foreach ($checklist as &$item) {
            if (!empty($item['conforming'])) continue;
            $repair = $submitted->get($item['id']);
            if ($repair) {
                $item['repaired_by_contractor'] = (bool) $repair['repaired'];
                $item['contractor_note'] = $repair['note'] ?? null;
            }
            if (empty($item['repaired_by_contractor'])) $unresolved = true;
        }
        unset($item);

        $application->update([
            'safety_checklist' => $checklist,
            'status' => $unresolved ? 'safety_returned' : 'safety_review',
        ]);

        return response()->json([
            'message' => $unresolved ? 'موارد باقی‌مانده را اصلاح و دوباره ثبت کنید.' : 'درخواست بازبینی مجدد برای واحد ایمنی ارسال شد.',
            'application' => $this->applicationData($application->fresh()->load(['documents', 'site', 'trainings'])),
        ]);
    }

    public function submitBankCorrection(Request $request)
    {
        $user = $this->requireContractor($request);
        $application = ContractorApplication::where('user_id', $user->id)->where('status', 'finance_returned')->firstOrFail();
        $data = $request->validate(['bank_name' => ['required', 'string', 'max:120'], 'bank_account_number' => ['required', 'string', 'max:50'], 'bank_iban' => ['required', 'regex:/^IR\\d{24}$/i']]);
        if (mb_strtolower(trim($data['bank_name'])) !== mb_strtolower(trim((string) $application->finance_required_bank))) {
            throw ValidationException::withMessages(['bank_name' => ['نام بانک باید مطابق بانک انتخاب‌شده توسط واحد مالی باشد.']]);
        }
        $application->update([...$data, 'status' => 'finance_review', 'finance_note' => null]);
        return response()->json(['application' => $this->applicationData($application->fresh()->load(['documents', 'site', 'trainings']))]);
    }

    public function departmentQueue(string $stage)
    {
        $status = ['legal' => 'legal_review', 'finance' => 'finance_review', 'hr' => 'hr_review', 'ceo' => 'ceo_review'][$stage] ?? abort(404);
        $query = ContractorApplication::with(['contractor:id,name,mobile', 'documents', 'site', 'trainings']);
        if ($stage === 'legal') $query->whereIn('status', ['legal_review', 'ready_for_next_unit']); else $query->where('status', $status);
        $applications = $query->latest()->paginate(25);
        return response()->json($this->queueData($applications));
    }

    public function departmentAction(Request $request, ContractorApplication $application, string $stage)
    {
        $config = ['legal' => ['legal', 'legal_review', 'finance_review'], 'finance' => ['finance', 'finance_review', 'hr_review'], 'hr' => ['hr', 'hr_review', 'ceo_review'], 'ceo' => ['ceo', 'ceo_review', 'contract_signed']][$stage] ?? abort(404);
        [$permission, $expected, $next] = $config;
        if ($stage === 'ceo' && $application->status === 'contract_signed' && $application->ceo_signature_path) {
            return response()->json(['application' => $this->applicationData($application->fresh()->load(['contractor', 'documents', 'site', 'trainings']))]);
        }
        abort_unless($application->status === $expected || ($stage === 'legal' && $application->status === 'ready_for_next_unit'), 409, 'وضعیت پرونده تغییر کرده است؛ کارتابل را به‌روزرسانی کنید.');
        $data = $request->validate(['action' => ['required', 'in:review,return,approve'], 'note' => ['nullable', 'string', 'max:2000'], 'contract_text' => ['required_if:action,approve', 'nullable', 'string', 'max:50000'], 'guarantee_required' => ['nullable', 'boolean'], 'guarantee_type' => ['nullable', Rule::in(['check', 'promissory_note'])], 'guarantee_amount' => ['nullable', 'integer', 'min:0'], 'guarantee_purpose' => ['nullable', 'string', 'max:160'], 'documents' => ['nullable', 'array'], 'documents.*.id' => ['required', 'integer'], 'documents.*.approved' => ['required', 'boolean'], 'documents.*.note' => ['nullable', 'string', 'max:1000'], 'required_bank' => ['nullable', 'string', 'max:120'], 'insurance_registered' => ['nullable', 'boolean'], 'insurance_reference' => ['nullable', 'string', 'max:100']]);
        $user = $request->user();
        $permissionName = $permission === 'ceo' ? 'contractworkflow.ceo.sign' : 'contractworkflow.'.$permission.($data['action'] === 'review' ? '.review' : '.approve');
        abort_unless($user->can($permissionName), 403);
        if ($stage === 'legal' && isset($data['documents'])) foreach ($data['documents'] as $review) $application->documents()->findOrFail($review['id'])->update(['legal_review_status' => $review['approved'] ? 'approved' : 'rejected', 'legal_review_note' => $review['note'] ?? null]);
        if ($data['action'] === 'return' && ($stage !== 'finance' || empty($data['required_bank']) || empty($data['note']))) throw ValidationException::withMessages(['note' => ['بانک مورد تأیید و توضیح برگشت را وارد کنید.']]);
        if ($data['action'] === 'approve') {
            if (!$user->staff_signature_path || !Storage::disk('local')->exists($user->staff_signature_path)) throw ValidationException::withMessages(['signature' => ['امضای اسکن‌شده کاربر در پروفایل ثبت نشده است.']]);
            if ($stage === 'legal') foreach (['vehicle_card', 'vehicle_insurance'] as $type) { $doc = $application->documents()->where('type', $type)->latest()->first(); if (!$doc || $doc->legal_review_status !== 'approved') throw ValidationException::withMessages(['documents' => ['کارت خودرو و بیمه‌نامه باید تأیید شوند.']]); }
            if ($stage === 'legal' && !empty($data['guarantee_required']) && (empty($data['guarantee_type']) || empty($data['guarantee_amount']) || empty($data['guarantee_purpose']))) throw ValidationException::withMessages(['guarantee' => ['نوع، مبلغ و بابت ضمانت را تکمیل کنید.']]);
            if ($stage === 'hr' && $application->supplemental_insurance_accepted && empty($data['insurance_registered'])) throw ValidationException::withMessages(['insurance_registered' => ['ثبت بیمه تکمیلی پیمانکار را تأیید کنید.']]);
        }
        $signatureKey = $stage === 'ceo' ? 'ceo_signature_path' : $stage.'_signature_path';
        $changes = ['status' => $data['action'] === 'return' ? 'finance_returned' : ($data['action'] === 'approve' ? $next : $expected), $stage.'_note' => $data['note'] ?? null];
        if ($data['action'] !== 'review') { $changes[$stage === 'ceo' ? 'ceo_signed_by' : $stage.'_reviewed_by'] = $user->id; $changes[$stage === 'ceo' ? 'ceo_signed_at' : $stage.'_reviewed_at'] = now(); }
        if ($data['action'] === 'approve') $changes[$signatureKey] = $this->snapshotStaffSignature($user, $stage.'-signatures');
        if ($stage === 'legal') $changes += ['legal_contract_text' => $data['contract_text'] ?? $application->legal_contract_text, 'legal_guarantee_required' => (bool)($data['guarantee_required'] ?? false), 'legal_guarantee_type' => $data['guarantee_type'] ?? null, 'legal_guarantee_amount' => $data['guarantee_amount'] ?? null, 'legal_guarantee_purpose' => $data['guarantee_purpose'] ?? null];
        if ($stage === 'finance' && $data['action'] === 'return') $changes['finance_required_bank'] = $data['required_bank'];
        if ($stage === 'hr') $changes += ['hr_supplemental_insurance_registered' => $data['insurance_registered'] ?? null, 'hr_insurance_reference' => $data['insurance_reference'] ?? null];
        $application->update($changes);
        return response()->json(['application' => $this->applicationData($application->fresh()->load(['contractor', 'documents', 'site', 'trainings']))]);
    }

    public function signedContract(Request $request, ContractorApplication $application)
    {
        abort_unless($application->user_id === $request->user()->id || $request->user()->can('contractworkflow.legal.review') || $request->user()->can('contractworkflow.ceo.sign'), 403);
        abort_unless($application->status === 'contract_signed', 404);
        $letterhead = CompanyLetterhead::first();
        return view('contractworkflow::contract', [
            'application' => $application,
            'letterhead' => $this->letterheadData($letterhead),
        ]);
    }

    public function letterhead()
    {
        return response()->json(['data' => $this->letterheadData(CompanyLetterhead::first())]);
    }

    public function saveLetterhead(Request $request)
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:180'],
            'brand_line' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:160'],
            'website' => ['nullable', 'string', 'max:180'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $record = CompanyLetterhead::first() ?? new CompanyLetterhead();
        $previousLogo = $record->logo_path;
        $record->fill(collect($data)->except(['logo', 'remove_logo'])->all());
        if ($request->hasFile('logo')) {
            $record->logo_path = $request->file('logo')->store('company-letterheads', 'local');
        } elseif ($request->boolean('remove_logo')) {
            $record->logo_path = null;
        }
        $record->save();

        if ($previousLogo && $previousLogo !== $record->logo_path) {
            Storage::disk('local')->delete($previousLogo);
        }

        return response()->json(['data' => $this->letterheadData($record), 'message' => 'سربرگ شرکت ذخیره شد.']);
    }

    private function letterheadData(?CompanyLetterhead $record): ?array
    {
        if (!$record) return null;
        $data = $record->only(['company_name', 'brand_line', 'registration_number', 'address', 'phone', 'email', 'website']);
        $data['logo_data_uri'] = null;
        if ($record->logo_path && Storage::disk('local')->exists($record->logo_path)) {
            $mime = Storage::disk('local')->mimeType($record->logo_path) ?: 'image/png';
            $data['logo_data_uri'] = 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($record->logo_path));
        }
        return $data;
    }

    public function sites()
    {
        return response()->json(['data' => ContractSite::where('is_active', true)->orderBy('name')->get()]);
    }

    public function createSite(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'contract_reference' => ['nullable', 'string', 'max:100'],
            'project_name' => ['nullable', 'string', 'max:160'],
        ]);
        $site = ContractSite::create($data);
        return response()->json(['site' => $site], 201);
    }

    public function employerContracts()
    {
        $allocated = ContractorApplication::query()
            ->selectRaw('site_id, vehicle_type, COUNT(*) as total')
            ->whereNotNull('site_id')
            ->whereNotIn('status', ['draft', 'submitted', 'transport_returned', 'rejected'])
            ->groupBy('site_id', 'vehicle_type')
            ->get()
            ->groupBy('site_id');

        $contracts = ContractSite::query()
            ->where('is_active', true)
            ->whereNotNull('contract_number')
            ->orderByDesc('id')
            ->get()
            ->map(function (ContractSite $contract) use ($allocated) {
                $contract->setAttribute('allocated_vehicle_counts', $allocated->get($contract->id, collect())
                    ->mapWithKeys(fn ($row) => [$row->vehicle_type => (int) $row->total]));
                return $contract;
            });

        return response()->json(['data' => $contracts, 'vehicle_types' => $this->vehicleTypes()]);
    }

    public function createEmployerContract(Request $request)
    {
        $types = array_keys($this->vehicleTypes());
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'contract_number' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'project_name' => ['required', 'string', 'max:160'],
            'vehicle_requests' => ['required', 'array', 'min:1'],
            'vehicle_requests.*.vehicle_type' => ['required', 'distinct', Rule::in($types)],
            'vehicle_requests.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        $contract = ContractSite::create([
            'name' => $data['project_name'],
            'project_name' => $data['project_name'],
            'contract_reference' => $data['contract_number'],
            'subject' => $data['subject'],
            'contract_number' => $data['contract_number'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'vehicle_requests' => $data['vehicle_requests'],
            'is_active' => true,
        ]);

        return response()->json(['contract' => $contract], 201);
    }

    public function transportQueue()
    {
        $applications = ContractorApplication::with(['contractor:id,name,mobile', 'documents', 'site'])
            ->where('status', 'submitted')->latest()->paginate(25);
        return response()->json($this->queueData($applications));
    }

    public function managementApplications()
    {
        $applications = ContractorApplication::with(['contractor:id,name,mobile', 'documents', 'site', 'trainings'])
            ->latest()
            ->get()
            ->map(fn ($application) => $this->applicationData($application))
            ->values();

        return response()->json(['data' => $applications]);
    }

    public function managementApplication(ContractorApplication $application)
    {
        $application->load(['contractor:id,name,mobile', 'documents', 'site', 'trainings']);
        return response()->json(['data' => $this->applicationData($application)]);
    }

    public function previewDocument(ContractorApplicationDocument $document)
    {
        abort_unless(in_array($document->mime_type, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'], true), 415, 'پیش‌نمایش این نوع تصویر پشتیبانی نمی‌شود.');
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function transportReview(Request $request, ContractorApplication $application)
    {
        abort_unless($application->status === 'submitted', 409, 'این پرونده در صف ترانسپورت نیست.');
        $data = $request->validate([
            'action' => ['required', 'in:review,return,reject,forward'],
            'note' => ['nullable', 'string', 'max:2000'],
            'site_id' => ['required_if:action,forward', 'nullable', 'exists:contract_sites,id'],
            'cooperation_start' => ['required_if:action,forward', 'nullable', 'date'],
            'cooperation_end' => ['required_if:action,forward', 'nullable', 'date', 'after_or_equal:cooperation_start'],
            'documents' => ['required', 'array'],
            'documents.*.id' => ['required', 'integer', 'exists:contractor_application_documents,id'],
            'documents.*.approved' => ['required', 'boolean'],
            'documents.*.note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($data['action'] === 'forward') {
            $employerContract = ContractSite::query()->whereKey($data['site_id'])->whereNotNull('contract_number')->first();
            abort_unless($employerContract, 422, 'پروژه باید از یک قرارداد کارفرمایی ثبت‌شده انتخاب شود.');
            $data['cooperation_start'] = $employerContract->start_date?->format('Y-m-d');
            $data['cooperation_end'] = $employerContract->end_date?->format('Y-m-d');
        }

        $application->load('documents');
        $reviews = collect($data['documents'])->keyBy('id');
        foreach ($application->documents as $document) {
            $review = $reviews->get($document->id);
            if (!$review) {
                throw ValidationException::withMessages(['documents' => ['وضعیت بررسی همه مدارک را مشخص کنید.']]);
            }
            $document->update([
                'review_status' => $review['approved'] ? 'approved' : 'rejected',
                'review_note' => $review['note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }

        if ($data['action'] === 'review') {
            return response()->json(['application' => $this->applicationData($application->fresh()->load(['contractor', 'documents', 'site', 'trainings']))]);
        }
        abort_unless($request->user()->can('contractworkflow.transport.approve'), 403);

        $allApproved = $application->documents()->where('review_status', '!=', 'approved')->doesntExist();
        if ($data['action'] === 'forward' && !$allApproved) {
            throw ValidationException::withMessages(['documents' => ['برای ارجاع به ایمنی، همه مدارک باید تأیید شوند.']]);
        }
        if ($data['action'] === 'return' && empty($data['note'])) {
            throw ValidationException::withMessages(['note' => ['دلیل برگشت پرونده را بنویسید.']]);
        }
        if ($data['action'] === 'reject' && empty($data['note'])) {
            throw ValidationException::withMessages(['note' => ['دلیل رد درخواست را بنویسید.']]);
        }

        $changes = [
            'transport_reviewed_by' => $request->user()->id,
            'transport_reviewed_at' => now(),
            'transport_note' => $data['note'] ?? null,
            'status' => match ($data['action']) {
                'forward' => 'safety_review',
                'return' => 'transport_returned',
                default => 'rejected',
            },
        ];
        if ($data['action'] === 'forward') {
            if (!$request->user()->staff_signature_path || !Storage::disk('local')->exists($request->user()->staff_signature_path)) {
                throw ValidationException::withMessages(['signature' => ['ابتدا تصویر امضای اسکن‌شده خود را در تعریف کاربر بارگذاری کنید.']]);
            }
            $changes['site_id'] = $data['site_id'];
            $changes['cooperation_start'] = $data['cooperation_start'];
            $changes['cooperation_end'] = $data['cooperation_end'];
            $changes['transport_signature_path'] = $this->snapshotStaffSignature($request->user(), 'transport-signatures');
        }
        $application->update($changes);

        return response()->json(['application' => $this->applicationData($application->fresh()->load(['contractor', 'documents', 'site', 'trainings']))]);
    }

    public function safetyQueue()
    {
        $applications = ContractorApplication::with(['contractor:id,name,mobile', 'documents', 'site', 'trainings'])
            ->whereIn('status', ['safety_review'])->latest()->paginate(25);
        return response()->json($this->queueData($applications));
    }

    public function checklist(string $vehicleType)
    {
        abort_unless(array_key_exists($vehicleType, $this->vehicleTypes()), 404);
        $items = SafetyChecklistItem::query()
            ->where('vehicle_type', $vehicleType)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SafetyChecklistItem $item) => ['id' => $item->item_key, 'label' => $item->label])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function checklistDefinitions()
    {
        $items = SafetyChecklistItem::query()
            ->orderBy('vehicle_type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('vehicle_type')
            ->map(fn ($rows) => $rows->map(fn (SafetyChecklistItem $item) => [
                'id' => $item->item_key,
                'label' => $item->label,
                'sort_order' => $item->sort_order,
                'is_active' => $item->is_active,
            ])->values());

        return response()->json(['vehicle_types' => $this->vehicleTypes(), 'data' => $items]);
    }

    public function createChecklistItem(Request $request, string $vehicleType)
    {
        abort_unless(array_key_exists($vehicleType, $this->vehicleTypes()), 404);
        $data = $request->validate(['label' => ['required', 'string', 'max:200']]);
        $sortOrder = ((int) SafetyChecklistItem::where('vehicle_type', $vehicleType)->max('sort_order')) + 10;
        $item = SafetyChecklistItem::create([
            'vehicle_type' => $vehicleType,
            'item_key' => (string) Str::uuid(),
            'label' => trim($data['label']),
            'sort_order' => $sortOrder,
            'is_active' => true,
        ]);

        return response()->json(['data' => [
            'id' => $item->item_key,
            'label' => $item->label,
            'sort_order' => $item->sort_order,
            'is_active' => $item->is_active,
        ]], 201);
    }

    public function updateChecklistItem(Request $request, string $vehicleType, string $itemKey)
    {
        $item = SafetyChecklistItem::where('vehicle_type', $vehicleType)
            ->where('item_key', $itemKey)
            ->firstOrFail();
        $data = $request->validate([
            'label' => ['required', 'string', 'max:200'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);
        $item->update($data);

        return response()->json(['data' => [
            'id' => $item->item_key,
            'label' => $item->label,
            'sort_order' => $item->sort_order,
            'is_active' => $item->is_active,
        ]]);
    }

    public function deleteChecklistItem(string $vehicleType, string $itemKey)
    {
        SafetyChecklistItem::where('vehicle_type', $vehicleType)
            ->where('item_key', $itemKey)
            ->firstOrFail()
            ->delete();

        return response()->json(['message' => 'پرسش از چک‌لیست حذف شد.']);
    }

    public function safetyReview(Request $request, ContractorApplication $application)
    {
        abort_unless($application->status === 'safety_review', 409, 'این پرونده در صف ایمنی نیست.');
        $data = $request->validate([
            'action' => ['required', 'in:review,return,approve'],
            'note' => ['nullable', 'string', 'max:2000'],
            'checklist' => ['required', 'array', 'min:1'],
            'checklist.*.id' => ['required', 'string', 'max:80'],
            'checklist.*.label' => ['required', 'string', 'max:200'],
            'checklist.*.conforming' => ['required', 'boolean'],
            'checklist.*.note' => ['nullable', 'string', 'max:1000'],
            'trainings' => ['required_if:action,approve', 'array'],
            'trainings.*.course_name' => ['required', 'string', 'max:160'],
            'trainings.*.training_date' => ['required', 'date'],
            'trainings.*.instructor' => ['nullable', 'string', 'max:160'],
            'letter_reference' => ['required_if:action,approve', 'nullable', 'string', 'max:100'],
            'letter_date' => ['required_if:action,approve', 'nullable', 'date'],
        ]);

        if ($data['action'] !== 'review') {
            abort_unless($request->user()->can('contractworkflow.safety.approve'), 403);
        }

        $hasNonconformity = collect($data['checklist'])->contains(fn ($item) => !$item['conforming']);
        $missingFinding = collect($data['checklist'])->contains(fn ($item) => !$item['conforming'] && empty($item['note']));
        if ($data['action'] === 'approve' && $hasNonconformity) {
            throw ValidationException::withMessages(['checklist' => ['برای تأیید نهایی، همه موارد باید منطبق باشند.']]);
        }
        if ($data['action'] === 'return' && (!$hasNonconformity || empty($data['note']) || $missingFinding)) {
            throw ValidationException::withMessages(['note' => ['برای برگشت پرونده، مورد عدم‌انطباق و توضیح آن را ثبت کنید.']]);
        }
        if ($data['action'] === 'approve' && empty($data['trainings'])) {
            throw ValidationException::withMessages(['trainings' => ['حداقل یک دوره ایمنی را ثبت کنید.']]);
        }

        $checklist = collect($data['checklist'])->map(fn ($item) => [
            'id' => $item['id'],
            'label' => $item['label'],
            'conforming' => (bool) $item['conforming'],
            'note' => $item['note'] ?? null,
            'repaired_by_contractor' => false,
            'contractor_note' => null,
        ])->values()->all();

        $changes = [
            'safety_checklist' => $checklist,
            'safety_reviewed_by' => $request->user()->id,
            'safety_reviewed_at' => now(),
            'safety_note' => $data['note'] ?? null,
            'status' => match ($data['action']) {
                'review' => 'safety_review',
                'return' => 'safety_returned',
                default => 'legal_review',
            },
        ];

        if ($data['action'] === 'approve') {
            if (!$request->user()->staff_signature_path || !Storage::disk('local')->exists($request->user()->staff_signature_path)) {
                throw ValidationException::withMessages(['signature' => ['ابتدا تصویر امضای اسکن‌شده خود را در تعریف کاربر بارگذاری کنید.']]);
            }
            $changes['safety_signature_path'] = $this->snapshotStaffSignature($request->user(), 'safety-signatures');
            $changes['safety_letter_reference'] = $data['letter_reference'];
            $changes['safety_letter_date'] = $data['letter_date'];
        }

        DB::transaction(function () use ($application, $changes, $data) {
            $application->update($changes);
            if ($data['action'] === 'approve') {
                $application->trainings()->delete();
                $application->trainings()->createMany(array_map(fn ($training) => [
                    'course_name' => $training['course_name'],
                    'training_date' => $training['training_date'],
                    'instructor' => $training['instructor'] ?? null,
                    'passed' => true,
                ], $data['trainings']));
            }
        });

        return response()->json(['application' => $this->applicationData($application->fresh()->load(['contractor', 'documents', 'site', 'trainings']))]);
    }

    public function downloadDocument(Request $request, ContractorApplicationDocument $document): BinaryFileResponse
    {
        $user = $request->user();
        $isOwner = $document->application()->where('user_id', $user->id)->exists();
        abort_unless($isOwner || collect(['transport', 'safety', 'legal', 'finance', 'hr', 'ceo'])->contains(fn ($stage) => $user->can('contractworkflow.'.$stage.'.review') || ($stage === 'ceo' && $user->can('contractworkflow.ceo.sign'))), 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        return response()->download(Storage::disk('local')->path($document->path), $document->original_name);
    }

    public function downloadSignature(Request $request, ContractorApplication $application, string $stage)
    {
        $user = $request->user();
        $isOwner = $application->user_id === $user->id;
        abort_unless($isOwner || collect(['transport', 'safety', 'legal', 'finance', 'hr'])->contains(fn ($unit) => $user->can('contractworkflow.'.$unit.'.review')) || $user->can('contractworkflow.ceo.sign'), 403);
        $column = match ($stage) {
            'contractor' => 'contractor_signature_path',
            'transport' => 'transport_signature_path',
            'safety' => 'safety_signature_path',
            'legal', 'finance', 'hr', 'ceo' => $stage.'_signature_path',
            default => abort(404),
        };
        $path = $application->{$column};
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        return response()->file(Storage::disk('local')->path($path));
    }

    private function requireContractor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user && $user->isContractor() && $user->is_active, 403, 'این بخش ویژه پیمانکاران است.');
        return $user;
    }

    private function contractorUser(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'mobile' => $user->mobile, 'is_contractor' => true];
    }

    private function storeSignature(string $dataUrl, string $folder): string
    {
        if (!preg_match('/^data:image\/(png|jpeg);base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
            throw ValidationException::withMessages(['signature' => ['امضای معتبر ثبت کنید.']]);
        }
        $contents = base64_decode($matches[2], true);
        if ($contents === false || strlen($contents) > 1400000) {
            throw ValidationException::withMessages(['signature' => ['حجم امضا بیش از حد مجاز است.']]);
        }
        $path = $folder.'/'.Str::uuid().'.png';
        Storage::disk('local')->put($path, $contents);
        return $path;
    }

    private function snapshotStaffSignature(User $user, string $folder): string
    {
        $source = $user->staff_signature_path;
        abort_unless($source && Storage::disk('local')->exists($source), 422, 'تصویر امضای اسکن‌شده کاربر ثبت نشده است.');
        $extension = pathinfo($source, PATHINFO_EXTENSION) ?: 'png';
        $destination = $folder.'/'.Str::uuid().'.'.$extension;
        Storage::disk('local')->copy($source, $destination);
        return $destination;
    }

    private function applicationData(ContractorApplication $application): array
    {
        return [
            'id' => $application->id,
            'status' => $application->status,
            'status_label' => self::STATUS_LABELS[$application->status] ?? ([
                'legal_review' => 'در انتظار بررسی حقوقی و قراردادها', 'finance_review' => 'در انتظار بررسی مالی',
                'finance_returned' => 'در انتظار اصلاح اطلاعات بانکی', 'hr_review' => 'در انتظار بررسی منابع انسانی',
                'ceo_review' => 'در انتظار امضای مدیرعامل', 'contract_signed' => 'قرارداد امضا و نهایی شد',
            ][$application->status] ?? $application->status),
            'owner_name' => $application->owner_name,
            'owner_national_code' => $application->owner_national_code,
            'owner_mobile' => $application->owner_mobile,
            'owner_address' => $application->owner_address,
            'is_driver_owner' => (bool) $application->is_driver_owner,
            'driver_name' => $application->driver_name,
            'driver_national_code' => $application->driver_national_code,
            'driver_mobile' => $application->driver_mobile,
            'vehicle_type' => $application->vehicle_type,
            'vehicle_plate' => $application->vehicle_plate,
            'vehicle_make' => $application->vehicle_make,
            'vehicle_model' => $application->vehicle_model,
            'vehicle_year' => $application->vehicle_year,
            'vehicle_vin' => $application->vehicle_vin,
            'bank_name' => $application->bank_name,
            'bank_account_number' => $application->bank_account_number,
            'bank_iban' => $application->bank_iban,
            'legal_contract_text' => $application->legal_contract_text,
            'legal_guarantee_required' => (bool) $application->legal_guarantee_required,
            'legal_guarantee_type' => $application->legal_guarantee_type,
            'legal_guarantee_amount' => $application->legal_guarantee_amount,
            'legal_guarantee_purpose' => $application->legal_guarantee_purpose,
            'finance_required_bank' => $application->finance_required_bank,
            'finance_note' => $application->finance_note,
            'hr_supplemental_insurance_registered' => $application->hr_supplemental_insurance_registered,
            'hr_insurance_reference' => $application->hr_insurance_reference,
            'legal_note' => $application->legal_note,
            'hr_note' => $application->hr_note,
            'ceo_signed_at' => $application->ceo_signed_at?->toIso8601String(),
            'signed_contract_url' => $application->status === 'contract_signed' ? url('/api/v1/contract-workflow/applications/'.$application->id.'/contract') : null,
            'supplemental_insurance_accepted' => $application->supplemental_insurance_accepted,
            'contractor_signature_path' => $application->contractor_signature_path,
            'contractor_signature_url' => $application->contractor_signature_path ? url('/api/v1/contract-workflow/applications/'.$application->id.'/signature/contractor') : null,
            'site' => $application->site,
            'cooperation_start' => $application->cooperation_start?->format('Y-m-d'),
            'cooperation_end' => $application->cooperation_end?->format('Y-m-d'),
            'transport_note' => $application->transport_note,
            'safety_checklist' => $application->safety_checklist ?? [],
            'safety_note' => $application->safety_note,
            'safety_letter_reference' => $application->safety_letter_reference,
            'safety_letter_date' => $application->safety_letter_date?->format('Y-m-d'),
            'transport_signature_url' => $application->transport_signature_path ? url('/api/v1/contract-workflow/applications/'.$application->id.'/signature/transport') : null,
            'safety_signature_url' => $application->safety_signature_path ? url('/api/v1/contract-workflow/applications/'.$application->id.'/signature/safety') : null,
            'legal_signature_url' => $application->legal_signature_path ? url('/api/v1/contract-workflow/applications/'.$application->id.'/signature/legal') : null,
            'finance_signature_url' => $application->finance_signature_path ? url('/api/v1/contract-workflow/applications/'.$application->id.'/signature/finance') : null,
            'hr_signature_url' => $application->hr_signature_path ? url('/api/v1/contract-workflow/applications/'.$application->id.'/signature/hr') : null,
            'ceo_signature_url' => $application->ceo_signature_path ? url('/api/v1/contract-workflow/applications/'.$application->id.'/signature/ceo') : null,
            'contractor' => $application->relationLoaded('contractor') && $application->contractor ? $this->contractorUser($application->contractor) : null,
            'documents' => $application->relationLoaded('documents') ? $application->documents->map(fn ($doc) => $this->documentData($doc))->values() : [],
            'trainings' => $application->relationLoaded('trainings') ? $application->trainings->map(fn ($training) => [
                'id' => $training->id,
                'course_name' => $training->course_name,
                'training_date' => $training->training_date?->format('Y-m-d'),
                'instructor' => $training->instructor,
                'passed' => $training->passed,
            ])->values() : [],
        ];
    }

    private function documentData(ContractorApplicationDocument $document): array
    {
        return [
            'id' => $document->id,
            'type' => $document->type,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'review_status' => $document->review_status,
            'review_note' => $document->review_note,
            'legal_review_status' => $document->legal_review_status,
            'legal_review_note' => $document->legal_review_note,
            'download_url' => url('/api/v1/contract-workflow/documents/'.$document->id.'/download'),
        ];
    }

    private function queueData($paginator): array
    {
        $paginator->getCollection()->transform(fn ($application) => $this->applicationData($application));
        return $paginator->toArray();
    }

    private function vehicleTypes(): array
    {
        return [
            'sedan' => 'خودرو سبک (سواری)', 'van' => 'ون', 'truck' => 'کامیون',
            'bus' => 'اتوبوس', 'minibus' => 'مینی‌بوس', 'pickup' => 'وانت', 'other' => 'سایر',
        ];
    }
}
