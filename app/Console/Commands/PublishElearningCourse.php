<?php

namespace App\Console\Commands;

use App\Models\ElearningCourse;
use App\Services\Elearning\MoodleClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Put a course that exists on the eLearning portal up for sale on the website.
 *
 *   php artisan elearning:publish-course DLT101 --price=5000 --days=30 --duration="4 weeks, about 3 hours a week"
 *
 * Title and description come from the portal course; run it again to update price or text.
 */
class PublishElearningCourse extends Command
{
    protected $signature = 'elearning:publish-course
        {shortname : Short name of the course on the eLearning portal, e.g. DLT101}
        {--price= : Price in KES}
        {--days= : Access period in days (empty = lifetime)}
        {--duration= : Typical duration shown to buyers, e.g. "4 weeks, about 3 hours a week"}
        {--summary= : Short summary for the course card (default: first sentence of the portal summary)}
        {--cover= : Path to a cover image to upload}
        {--hidden : Create it but keep it off sale}';

    protected $description = 'Publish an eLearning portal course for sale on the website (or update it)';

    public function handle(MoodleClient $moodle): int
    {
        $remote = $moodle->courseByShortname($this->argument('shortname'));
        if (!$remote) {
            $this->error('No course with short name "' . $this->argument('shortname') . '" on the eLearning portal.');
            return self::FAILURE;
        }

        $course = ElearningCourse::withTrashed()->firstOrNew(['moodle_course_id' => (int) $remote['id']]);
        if ($course->trashed()) {
            $course->restore();
        }

        $price = $this->option('price') ?? $course->price;
        if (!$price || !is_numeric($price) || $price < 1) {
            $this->error('Give a price with --price=5000 (KES).');
            return self::FAILURE;
        }

        $description = trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br />', '</li>'], ["\n\n", "\n", "\n", "\n"], $remote['summary'] ?? ''))));
        $description = preg_replace("/\n{3,}/", "\n\n", $description);

        $course->fill([
            'title' => $remote['fullname'],
            'price' => $price,
            'access_days' => $this->option('days') !== null ? ((int) $this->option('days') ?: null) : $course->access_days,
            'duration_text' => $this->option('duration') ?? $course->duration_text,
            'summary' => $this->option('summary') ?? ($course->summary ?: Str::limit(Str::before($description, "\n"), 240)),
            'description' => $description ?: $course->description,
            'is_active' => !$this->option('hidden'),
        ]);

        if ($cover = $this->option('cover')) {
            if (!is_readable($cover)) {
                $this->error("Cover image not readable: {$cover}");
                return self::FAILURE;
            }
            $path = 'elearning/' . Str::slug($remote['shortname']) . '-' . time() . '.' . pathinfo($cover, PATHINFO_EXTENSION);
            Storage::disk('public')->put($path, file_get_contents($cover));
            $course->cover_image = $path;
        }

        $course->save();

        $this->info(($course->wasRecentlyCreated ? 'Published' : 'Updated') . ": {$course->title}");
        $this->line('  Price: KES ' . number_format((float) $course->price) . ' · ' . $course->accessLabel() . ($course->is_active ? '' : ' · HIDDEN'));
        $this->line('  Portal course id: ' . $course->moodle_course_id);
        $this->line('  Page: ' . route('elearning.show', $course));
        return self::SUCCESS;
    }
}
