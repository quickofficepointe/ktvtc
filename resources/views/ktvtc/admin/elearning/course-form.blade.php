@extends('ktvtc.admin.layout.adminlayout')

@section('title', $course->exists ? 'Edit Online Course' : 'Add Online Course')
@section('subtitle', 'What learners buy on the website, and which eLearning portal course it unlocks')

@section('content')
@php
    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-primary focus:border-transparent';
    $label = 'block text-sm font-medium text-gray-700 mb-1';
@endphp

@if($errors->any())
    <div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700">
        <ul class="list-disc list-inside">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" enctype="multipart/form-data"
      action="{{ $course->exists ? route('admin.elearning.courses.update', $course->id) : route('admin.elearning.courses.store') }}"
      class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    @csrf
    @if($course->exists) @method('PUT') @endif

    <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 p-6 space-y-5">
        <div>
            <label for="title" class="{{ $label }}">Title</label>
            <input id="title" name="title" required maxlength="150" value="{{ old('title', $course->title) }}" class="{{ $input }}">
        </div>
        <div>
            <label for="summary" class="{{ $label }}">Short summary <span class="text-gray-400 font-normal">(shown on the course card)</span></label>
            <textarea id="summary" name="summary" rows="2" maxlength="500" class="{{ $input }}">{{ old('summary', $course->summary) }}</textarea>
        </div>
        <div>
            <label for="description" class="{{ $label }}">Description <span class="text-gray-400 font-normal">(what they will learn, who it is for)</span></label>
            <textarea id="description" name="description" rows="10" class="{{ $input }}">{{ old('description', $course->description) }}</textarea>
        </div>
        <div>
            <label for="cover" class="{{ $label }}">Cover image <span class="text-gray-400 font-normal">(16:9, max 3 MB)</span></label>
            @if($course->coverUrl())
                <img src="{{ $course->coverUrl() }}" alt="" class="w-48 aspect-video object-cover rounded-lg border mb-2">
            @endif
            <input id="cover" name="cover" type="file" accept="image/*" class="text-sm">
        </div>
    </div>

    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-5">
            <div>
                <label for="price" class="{{ $label }}">Price (KES)</label>
                <input id="price" name="price" type="number" min="1" step="1" required value="{{ old('price', $course->price ? (int) $course->price : '') }}" class="{{ $input }}">
            </div>
            <div>
                <label for="moodle_course_id" class="{{ $label }}">eLearning portal course id</label>
                <div class="flex gap-2">
                    <input id="moodle_course_id" name="moodle_course_id" type="number" min="2" required value="{{ old('moodle_course_id', $course->moodle_course_id) }}" class="{{ $input }}">
                    <button type="button" id="checkCourse" class="px-3 rounded-lg border border-gray-300 text-sm font-medium hover:bg-gray-50">Check</button>
                </div>
                <p id="checkResult" class="text-xs mt-1 text-gray-500">The number after <code>?id=</code> in the portal course address.</p>
            </div>
            <div>
                <label for="access_days" class="{{ $label }}">Access period (days)</label>
                <input id="access_days" name="access_days" type="number" min="1" placeholder="Leave empty for lifetime access" value="{{ old('access_days', $course->access_days) }}" class="{{ $input }}">
            </div>
            <div>
                <label for="duration_text" class="{{ $label }}">Typical duration</label>
                <input id="duration_text" name="duration_text" maxlength="100" placeholder="e.g. 6 weeks, about 3 hours a week" value="{{ old('duration_text', $course->duration_text) }}" class="{{ $input }}">
            </div>
            <div>
                <label for="course_id" class="{{ $label }}">Related college course <span class="text-gray-400 font-normal">(optional)</span></label>
                <select id="course_id" name="course_id" class="{{ $input }}">
                    <option value="">None</option>
                    @foreach($collegeCourses as $c)
                        <option value="{{ $c->id }}" @selected((string) old('course_id', $course->course_id) === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4 items-end">
                <div>
                    <label for="sort_order" class="{{ $label }}">Order</label>
                    <input id="sort_order" name="sort_order" type="number" min="0" value="{{ old('sort_order', $course->sort_order ?? 0) }}" class="{{ $input }}">
                </div>
                <label class="flex items-center gap-2 pb-3 text-sm font-medium text-gray-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $course->is_active)) class="rounded border-gray-300 text-primary">
                    On sale
                </label>
            </div>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="flex-1 px-4 py-3 bg-primary hover:bg-red-700 text-white rounded-lg font-semibold">Save</button>
            <a href="{{ route('admin.elearning.courses') }}" class="px-4 py-3 rounded-lg border border-gray-300 font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
        </div>
    </div>
</form>

@if($course->exists)
    <form method="POST" action="{{ route('admin.elearning.courses.destroy', $course->id) }}" class="mt-6"
          onsubmit="return confirm('Remove this course from sale? Learners who already paid keep their access.')">
        @csrf @method('DELETE')
        <button class="text-sm text-red-600 hover:underline">Remove from sale</button>
    </form>
@endif

<script>
document.getElementById('checkCourse').addEventListener('click', function () {
    const out = document.getElementById('checkResult');
    const id = document.getElementById('moodle_course_id').value;
    if (!id) { out.textContent = 'Enter the course id first.'; return; }
    out.className = 'text-xs mt-1 text-gray-500';
    out.textContent = 'Checking the portal…';
    fetch('{{ route('admin.elearning.courses.check') }}', {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}'},
        body: JSON.stringify({moodle_course_id: id})
    }).then(r => r.json()).then(d => {
        out.className = 'text-xs mt-1 ' + (d.success ? 'text-green-700' : 'text-red-700');
        out.textContent = d.message || 'No answer from the portal.';
    }).catch(() => { out.className = 'text-xs mt-1 text-red-700'; out.textContent = 'Could not reach the portal.'; });
});
</script>
@endsection
