@extends('layouts.super-admin')

@section('title', 'Encode customer ticket')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <header><p class="text-sm font-semibold text-blue-700">Ticket management</p><h2 class="mt-1 text-3xl font-bold">Encode a customer ticket</h2><p class="mt-2 text-sm text-slate-600">Record a submission received outside the public form.</p></header>
    @if ($errors->any())<div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <x-ui.card><form method="post" action="{{ route('tickets.store') }}" class="space-y-5 p-5 sm:p-7">@csrf
        <div class="grid gap-5 sm:grid-cols-2">
            <label class="block text-sm font-medium">Customer name<input name="customer_name" required maxlength="160" value="{{ old('customer_name') }}" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('customer_name')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
            <label class="block text-sm font-medium">Subject<input name="subject" required maxlength="200" value="{{ old('subject') }}" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('subject')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
            <label class="block text-sm font-medium">Email address<input name="customer_email" type="email" maxlength="254" value="{{ old('customer_email') }}" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('customer_email')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
            <label class="block text-sm font-medium">Phone number<input name="customer_phone" type="tel" maxlength="40" value="{{ old('customer_phone') }}" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('customer_phone')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <label class="block text-sm font-medium">Category<select name="category" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">Choose</option>@foreach($categories as $category)<option value="{{ $category->value }}" @selected(old('category') === $category->value)>{{ $category->name }}</option>@endforeach</select>@error('category')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
            <label class="block text-sm font-medium">Priority<select name="priority" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">Choose</option>@foreach($priorities as $priority)<option value="{{ $priority->value }}" @selected(old('priority', 'normal') === $priority->value)>{{ $priority->name }}</option>@endforeach</select>@error('priority')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
        </div>
        <label class="block text-sm font-medium">Customer-selected department<select name="customer_selected_department_id" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">Choose</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected(old('customer_selected_department_id') == $department->id)>{{ $department->name }}</option>@endforeach</select>@error('customer_selected_department_id')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
        <label class="block text-sm font-medium">Customer description<textarea name="customer_description" required maxlength="10000" rows="6" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">{{ old('customer_description') }}</textarea>@error('customer_description')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
        <button type="submit" class="rounded-lg bg-blue-700 px-5 py-3 text-sm font-semibold text-white">Save ticket</button>
    </form></x-ui.card>
</div>
@endsection
