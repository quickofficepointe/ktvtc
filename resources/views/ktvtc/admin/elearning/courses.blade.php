@extends('ktvtc.admin.layout.adminlayout')

@section('title', 'Online Courses for Sale')
@section('subtitle', 'Self-paced courses sold on the website and delivered on the eLearning portal')

@section('header-actions')
<a href="{{ route('admin.elearning.courses.create') }}" class="px-4 py-2 bg-primary hover:bg-red-700 text-white rounded-lg font-medium flex items-center gap-2">
    <i class="fas fa-plus"></i><span>Add online course</span>
</a>
@endsection

@section('content')
@unless($moodleReady)
    <div class="mb-6 p-4 rounded-lg bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm">
        <strong>The eLearning portal is not connected yet.</strong> Learners can pay, but access can't be set up until
        MOODLE_URL and MOODLE_TOKEN are in the website's .env (run <code>php local/kenswedenrol/cli/setup.php</code> on the portal server).
    </div>
@endunless

<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-600 text-xs uppercase tracking-wide">
            <tr>
                <th class="text-left px-5 py-3">Course</th>
                <th class="text-right px-5 py-3">Price</th>
                <th class="text-left px-5 py-3">Portal course</th>
                <th class="text-left px-5 py-3">Access</th>
                <th class="text-right px-5 py-3">Enrolled</th>
                <th class="text-left px-5 py-3">On sale</th>
                <th class="px-5 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($courses as $course)
                <tr class="hover:bg-gray-50">
                    <td class="px-5 py-3">
                        <div class="font-semibold text-gray-900">{{ $course->title }}</div>
                        <a href="{{ route('elearning.show', $course) }}" target="_blank" class="text-xs text-gray-500 hover:text-primary">/online-courses/{{ $course->slug }}</a>
                    </td>
                    <td class="px-5 py-3 text-right font-medium">KES {{ number_format($course->price) }}</td>
                    <td class="px-5 py-3">
                        <a href="{{ config('elearning.moodle_url') }}/course/view.php?id={{ $course->moodle_course_id }}" target="_blank" class="text-primary hover:underline">#{{ $course->moodle_course_id }}</a>
                    </td>
                    <td class="px-5 py-3 text-gray-600">{{ $course->accessLabel() }}</td>
                    <td class="px-5 py-3 text-right">{{ $course->active_orders_count }}</td>
                    <td class="px-5 py-3">
                        @if($course->is_active)
                            <span class="px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">On sale</span>
                        @else
                            <span class="px-2 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Hidden</span>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-right whitespace-nowrap">
                        <a href="{{ route('admin.elearning.courses.edit', $course->id) }}" class="text-primary hover:underline font-medium">Edit</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-5 py-12 text-center text-gray-500">
                        <i class="fas fa-laptop text-3xl text-gray-300 mb-3 block"></i>
                        No online courses yet. Create the course on the eLearning portal first, then
                        <a href="{{ route('admin.elearning.courses.create') }}" class="text-primary font-medium hover:underline">add it here</a> with its price.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
