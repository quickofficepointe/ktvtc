<?php

namespace App\Services\Elearning;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Talks to the Moodle portal (elearning.ktvtc.ac.ke) through the restricted
 * "Kenswed website enrolment" web service (local_kenswedenrol on the Moodle side).
 */
class MoodleClient
{
    public function isConfigured(): bool
    {
        return (bool) config('elearning.moodle_token') && (bool) config('elearning.moodle_url');
    }

    /** Connection test: returns the site name. */
    public function siteName(): string
    {
        return (string) ($this->call('core_webservice_get_site_info')['sitename'] ?? '');
    }

    /** @return array{id:int, fullname:string, shortname:string, visible:int}|null */
    public function course(int $courseId): ?array
    {
        $courses = $this->call('core_course_get_courses_by_field', ['field' => 'id', 'value' => $courseId])['courses'] ?? [];
        return $courses[0] ?? null;
    }

    /** @return array{id:int, fullname:string, shortname:string, summary:string, visible:int}|null */
    public function courseByShortname(string $shortname): ?array
    {
        $courses = $this->call('core_course_get_courses_by_field', ['field' => 'shortname', 'value' => $shortname])['courses'] ?? [];
        return $courses[0] ?? null;
    }

    /** @return array{id:int, username:string, email:string, suspended?:bool}|null */
    public function userByEmail(string $email): ?array
    {
        return $this->userBy('email', $email);
    }

    public function usernameExists(string $username): bool
    {
        return $this->userBy('username', $username) !== null;
    }

    /** Creates a manual-auth account that must change its password at first login. Returns the Moodle user id. */
    public function createUser(string $username, string $password, string $firstName, string $lastName, string $email, string $phone): int
    {
        $result = $this->call('core_user_create_users', ['users' => [[
            'username' => $username,
            'password' => $password,
            'firstname' => $firstName,
            'lastname' => $lastName,
            'email' => $email,
            'phone1' => $phone,
            'auth' => 'manual',
            'preferences' => [['type' => 'auth_forcepasswordchange', 'value' => '1']],
        ]]]);

        $id = (int) ($result[0]['id'] ?? 0);
        if (!$id) {
            throw new MoodleException('Moodle did not return the new account id.');
        }
        return $id;
    }

    /** Enrols as student. $until = 0 means no end date. Enrolling again just updates the dates. */
    public function enrol(int $userId, int $courseId, int $until = 0): void
    {
        $enrolment = [
            'roleid' => (int) config('elearning.student_role_id'),
            'userid' => $userId,
            'courseid' => $courseId,
            'timestart' => now()->subMinute()->timestamp,
        ];
        if ($until > 0) {
            $enrolment['timeend'] = $until;
        }
        $this->call('enrol_manual_enrol_users', ['enrolments' => [$enrolment]]);
    }

    private function userBy(string $field, string $value): ?array
    {
        $users = $this->call('core_user_get_users_by_field', ['field' => $field, 'values' => [$value]]);
        return is_array($users) && isset($users[0]['id']) ? $users[0] : null;
    }

    /**
     * @throws MoodleException on network errors, HTTP errors or a Moodle exception
     */
    private function call(string $function, array $params = []): mixed
    {
        if (!$this->isConfigured()) {
            throw new MoodleException('The eLearning portal connection is not set up (MOODLE_URL / MOODLE_TOKEN).');
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('elearning.timeout', 20))
                ->connectTimeout(10)
                ->post(config('elearning.moodle_url') . '/webservice/rest/server.php', [
                    'wstoken' => config('elearning.moodle_token'),
                    'wsfunction' => $function,
                    'moodlewsrestformat' => 'json',
                ] + $params);
        } catch (\Throwable $e) {
            throw new MoodleException("Could not reach the eLearning portal ({$function}): " . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new MoodleException("eLearning portal returned HTTP {$response->status()} for {$function}.");
        }

        $data = $response->json();
        // Moodle answers 200 even for errors: {"exception": ..., "errorcode": ..., "message": ...}
        if (is_array($data) && isset($data['exception'])) {
            Log::warning('Moodle web service error', ['function' => $function, 'errorcode' => $data['errorcode'] ?? null, 'message' => $data['message'] ?? null]);
            throw new MoodleException(trim(($data['message'] ?? 'Moodle error') . ' [' . ($data['errorcode'] ?? 'unknown') . ']'));
        }

        return $data;
    }
}
