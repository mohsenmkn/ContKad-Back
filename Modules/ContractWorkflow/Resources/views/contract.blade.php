<!doctype html>
<html lang="fa" dir="rtl">
<head><meta charset="utf-8"><title>قرارداد همکاری پیمانکار</title><style>
body{font-family:Tahoma,Arial,sans-serif;color:#172b2a;line-height:2;margin:32px auto;max-width:900px;padding:28px;border:1px solid #ccd8d6}h1{text-align:center}pre{white-space:pre-wrap;font:inherit}.signatures{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-top:36px}.sign{border-top:1px solid #849390;text-align:center;padding-top:8px}.sign img{height:70px;max-width:150px;object-fit:contain}button{padding:10px 18px}@media print{button{display:none}body{border:0;margin:0;max-width:none}}
.letterhead{display:flex;align-items:center;gap:18px;border-bottom:3px solid #147986;padding-bottom:14px;margin-bottom:24px}.letterhead img{width:84px;height:84px;object-fit:contain}.brand{flex:1}.brand h2{margin:0;color:#123c46}.brand p{margin:0;color:#536b70}.company-details{font-size:12px;text-align:left;line-height:1.8}.company-address{font-size:12px;margin-top:8px}@media print{.letterhead{break-inside:avoid}}</style></head><body>
<button onclick="window.print()">چاپ / ذخیره به صورت PDF</button>
@if($letterhead)
<header class="letterhead">
@if($letterhead['logo_data_uri'])<img src="{{ $letterhead['logo_data_uri'] }}" alt="Company logo">@endif
<div class="brand"><h2>{{ $letterhead['company_name'] }}</h2>@if($letterhead['brand_line'])<p>{{ $letterhead['brand_line'] }}</p>@endif</div>
<div class="company-details">@if($letterhead['registration_number'])<div>شماره ثبت: {{ $letterhead['registration_number'] }}</div>@endif @if($letterhead['phone'])<div>تلفن: {{ $letterhead['phone'] }}</div>@endif @if($letterhead['email'])<div>{{ $letterhead['email'] }}</div>@endif @if($letterhead['website'])<div>{{ $letterhead['website'] }}</div>@endif</div>
</header>
@if($letterhead['address'])<div class="company-address">نشانی: {{ $letterhead['address'] }}</div>@endif
@endif<h1>قرارداد همکاری</h1>
<p>پیمانکار: {{ $application->owner_name }} | خودرو: {{ $application->vehicle_make }} {{ $application->vehicle_model }} | پلاک: {{ $application->vehicle_plate }}</p>
<p>محل خدمت: {{ $application->site?->name }} | مدت همکاری: {{ $application->cooperation_start?->format('Y/m/d') }} تا {{ $application->cooperation_end?->format('Y/m/d') }}</p>
@if($application->legal_guarantee_required)<p>ضمانت: {{ $application->legal_guarantee_type === 'check' ? 'چک' : 'سفته' }}، مبلغ {{ number_format($application->legal_guarantee_amount) }}، بابت {{ $application->legal_guarantee_purpose }}</p>@endif
<pre>{{ $application->legal_contract_text }}</pre>
<section class="signatures">
@foreach(['contractor'=>'پیمانکار','transport'=>'ترانسپورت','safety'=>'ایمنی','legal'=>'حقوقی و قراردادها','finance'=>'مالی','hr'=>'منابع انسانی','ceo'=>'مدیرعامل'] as $stage=>$label)
<div class="sign">@php($path=$application->{$stage.'_signature_path'})@if($path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path))<img src="data:{{ \Illuminate\Support\Facades\Storage::disk('local')->mimeType($path) }};base64,{{ base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($path)) }}">@endif<br>{{ $label }}</div>
@endforeach
</section></body></html>
