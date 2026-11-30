@extends('layouts.app')

@section('title', 'Online Courses - Kenswed Technical College')

@section('content')
<section class="bg-gradient-to-r from-[#B91C1C] to-[#BF1F30] py-14 text-white">
    <div class="container mx-auto px-4 text-center">
        <p class="text-sm font-semibold uppercase tracking-wider opacity-80 mb-2">Kenswed eLearning</p>
        <h1 class="text-4xl md:text-5xl font-bold mb-4">Online courses, at your own pace</h1>
        <p class="text-lg opacity-90 max-w-2xl mx-auto">Pay once by M-Pesa and start straight away. Your login details for the eLearning portal arrive by SMS and email.</p>
    </div>
</section>

<section class="py-14 bg-gray-50">
    <div class="container mx-auto px-4">
        @if($courses->isEmpty())
            <div class="max-w-xl mx-auto text-center py-16 bg-white rounded-xl shadow-sm border border-gray-200">
                <i class="fas fa-laptop text-4xl text-gray-300 mb-4"></i>
                <h2 class="text-xl font-semibold text-gray-800 mb-2">No online courses yet</h2>
                <p class="text-gray-600 mb-6">New self-paced courses are on the way. In the meantime, explore our full-time and part-time programmes.</p>
                <a href="{{ url('/courses') }}" class="inline-block bg-[#B91C1C] hover:bg-[#991B1B] text-white font-semibold px-6 py-3 rounded-lg">See all courses</a>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                @foreach($courses as $course)
                    <article class="bg-white rounded-xl shadow-sm hover:shadow-lg transition-shadow border border-gray-200 overflow-hidden flex flex-col">
                        <a href="{{ route('elearning.show', $course) }}" class="block aspect-video bg-gradient-to-br from-[#8c2f39] to-[#0b3d91] relative">
                            @if($course->coverUrl())
                                <img src="{{ $course->coverUrl() }}" alt="" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
                            @else
                                <span class="absolute inset-0 flex items-center justify-center text-white/80"><i class="fas fa-laptop-code text-5xl"></i></span>
                            @endif
                            <span class="absolute top-3 left-3 bg-white/95 text-gray-800 text-xs font-semibold px-2 py-1 rounded">Self-paced</span>
                        </a>
                        <div class="p-6 flex flex-col flex-1">
                            <h2 class="text-lg font-bold text-gray-900 mb-2">
                                <a href="{{ route('elearning.show', $course) }}" class="hover:text-[#B91C1C]">{{ $course->title }}</a>
                            </h2>
                            @if($course->summary)
                                <p class="text-sm text-gray-600 mb-4 line-clamp-3">{{ $course->summary }}</p>
                            @endif
                            <ul class="text-sm text-gray-600 space-y-1 mb-5">
                                @if($course->duration_text)
                                    <li><i class="far fa-clock w-5 text-gray-400"></i> {{ $course->duration_text }}</li>
                                @endif
                                <li><i class="fas fa-infinity w-5 text-gray-400"></i> {{ $course->accessLabel() }}</li>
                            </ul>
                            <div class="mt-auto flex items-center justify-between pt-4 border-t border-gray-100">
                                <span class="text-xl font-bold text-gray-900">KES {{ number_format($course->price) }}</span>
                                <a href="{{ route('elearning.show', $course) }}" class="bg-[#B91C1C] hover:bg-[#991B1B] text-white text-sm font-semibold px-5 py-2.5 rounded-lg">Enrol now</a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        <p class="text-center text-sm text-gray-500 mt-10">
            Already enrolled? <a href="{{ config('elearning.moodle_url') }}" class="text-[#B91C1C] font-semibold hover:underline" target="_blank" rel="noopener">Log in to eLearning</a>
        </p>
    </div>
</section>
@endsection
