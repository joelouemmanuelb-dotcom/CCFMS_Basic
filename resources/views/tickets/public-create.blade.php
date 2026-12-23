<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Submit a ticket - {{ config('app.name') }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <main class="mx-auto max-w-3xl space-y-6 px-4 py-10 sm:px-6">
        <header><p class="text-sm font-semibold text-blue-700">Customer support</p><h1 class="mt-2 text-3xl font-bold">Submit a ticket</h1><p class="mt-2 text-slate-600">Describe your concern and provide at least one way for us to contact you.</p></header>
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"><p class="font-semibold">Review the highlighted information.</p><ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="post" action="{{ route('public-tickets.store') }}" class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
            <div class="grid gap-5 sm:grid-cols-2">
                <label class="block text-sm font-medium">Full name<input name="customer_name" required maxlength="160" value="{{ old('customer_name') }}" autocomplete="name" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('customer_name')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium">Subject<input name="subject" required maxlength="200" value="{{ old('subject') }}" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('subject')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium">Email address (optional)<input name="customer_email" type="email" maxlength="254" value="{{ old('customer_email') }}" autocomplete="email" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('customer_email')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror</label>
                <label class="block text-sm font-medium">Phone number (optional)<input name="customer_phone" type="tel" maxlength="40" value="{{ old('customer_phone') }}" autocomplete="tel" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">@error('customer_phone')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror</label>
            </div>
            <label class="block text-sm font-medium">Category<select name="category" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">Choose a category</option>@foreach ($categories as $category)<option value="{{ $category->value }}" @selected(old('category') === $category->value)>{{ $category->name }}</option>@endforeach</select>@error('category')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror</label>
            <label class="block text-sm font-medium">Department related to your ticket<select name="customer_selected_department_id" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">Choose a department</option>@foreach ($departments as $department)<option value="{{ $department->id }}" @selected(old('customer_selected_department_id') == $department->id)>{{ $department->name }}</option>@endforeach</select><span class="mt-1 block text-xs font-normal text-slate-500">This records your selection; future ticket handling may be determined separately.</span>@error('customer_selected_department_id')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror</label>
            <label class="block text-sm font-medium">Description<textarea name="customer_description" required rows="6" maxlength="10000" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5">{{ old('customer_description') }}</textarea>@error('customer_description')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror</label>
            <fieldset class="space-y-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-slate-700">
                <legend class="px-1 font-semibold">Privacy notice</legend>
                <p><strong>Draft requiring VITRUWASCO organizational review:</strong> This placeholder must be replaced with approved privacy information before the form is used. Please avoid including information that is not needed to describe your concern.</p>
                <label class="flex items-start gap-2"><input type="checkbox" name="privacy_acknowledged" value="1" required @checked(old('privacy_acknowledged')) class="mt-1"><span>I have read this draft notice.</span></label>
                @error('privacy_acknowledged')<span class="block text-rose-700">{{ $message }}</span>@enderror
            </fieldset>
            <button type="submit" class="rounded-lg bg-blue-700 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-800">Submit ticket</button>
        </form>
    </main>
</body>
</html>
