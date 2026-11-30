<?php

namespace Tests\Feature\Api;

use App\Logging\RedactSensitiveData;
use App\Models\AutomationLog;
use App\Models\ServiceHour;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * SEC11: credentials, tokens and free-text personal details are not logged.
 */
class SafeLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_sec11_file_log_channels_have_the_redaction_tap(): void
    {
        foreach (['single', 'daily'] as $channel) {
            $this->assertContains(
                RedactSensitiveData::class,
                config("logging.channels.$channel.tap", []),
                "Channel [$channel] must redact sensitive data."
            );
        }
    }

    public function test_sec11_redaction_tap_removes_passwords_and_tokens_from_log_output(): void
    {
        $path = storage_path('logs/redaction-test.log');
        File::delete($path);

        config(['logging.channels.redaction_test' => [
            'driver' => 'single',
            'path' => $path,
            'tap' => [RedactSensitiveData::class],
        ]]);

        $token = '12|'.str_repeat('a1B2', 12);

        Log::channel('redaction_test')->info("Header was Bearer $token", [
            'password' => 'Hunter2!',
            'nested' => ['authorization' => "Bearer $token", 'safe' => 'kept'],
        ]);

        $written = File::get($path);
        File::delete($path);

        $this->assertStringNotContainsString('Hunter2!', $written);
        $this->assertStringNotContainsString($token, $written);
        $this->assertStringContainsString('[REDACTED]', $written);
        $this->assertStringContainsString('kept', $written);
    }

    public function test_sec11_automation_log_rows_are_scrubbed_before_saving(): void
    {
        $log = AutomationLog::create([
            'event' => 'test',
            'attempt' => 1,
            'status' => 'success',
            'message' => 'Used Bearer 5|'.str_repeat('Z', 40),
            'context' => ['token' => 'secret-value', 'activity_id' => 3],
        ]);

        $fresh = $log->fresh();

        $this->assertSame('[REDACTED]', $fresh->context['token']);
        $this->assertSame(3, $fresh->context['activity_id']);
        $this->assertStringNotContainsString(str_repeat('Z', 40), $fresh->message);
    }

    public function test_sec11_rejection_reason_text_is_not_copied_into_logs(): void
    {
        $record = ServiceHour::factory()->create();
        $this->actingAsAdmin();

        $this->patchJson("/api/service-hours/{$record->id}/reject", [
            'reason' => 'Student phone 0917-000-0000 did not match',
        ])->assertOk();

        $logged = AutomationLog::where('event', 'service_hour_rejection')->firstOrFail();

        $this->assertStringNotContainsString('0917', json_encode($logged->context));
        $this->assertArrayHasKey('reason_length', $logged->context);
    }

    public function test_sec11_invalid_reservation_values_are_not_logged(): void
    {
        $this->actingAsStudent();

        $this->postJson('/api/reservations', [
            'activity_id' => 'DROP TABLE users',
            'request_key' => 'not-a-uuid',
        ])->assertStatus(422);

        $logged = AutomationLog::latest('id')->firstOrFail();

        $this->assertStringNotContainsString('DROP TABLE', json_encode($logged->context));
        $this->assertEqualsCanonicalizing(['activity_id', 'request_key'], $logged->context['invalid_fields']);
    }
}
