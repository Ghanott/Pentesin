<?php

namespace Tests\Feature;

use App\Models\LlmProfile;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_login_and_operator_can_view_it(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('Mulai pemindaian');
    }

    public function test_profile_api_key_is_encrypted_and_never_returned_to_settings(): void
    {
        $this->actingAs(User::factory()->create())->post(route('profiles.store'), [
            'name' => 'Hunter lokal', 'model' => 'hunter', 'api_base' => 'http://localhost:20128/v1', 'api_key' => 'test-secret-key',
        ])->assertRedirect(route('settings'));
        $profile = LlmProfile::firstOrFail();
        $this->assertNotSame('test-secret-key', $profile->getRawOriginal('api_key'));
        $this->assertSame('test-secret-key', $profile->api_key);
        $this->assertSame('Hunter lokal', $profile->name);
        $this->assertSame('openai/hunter', $profile->runnerProfile()['model']);
        $this->actingAs(User::first())->get(route('settings'))->assertOk()->assertDontSee('test-secret-key')->assertSee('Key tersimpan')->assertSee('Hunter lokal')->assertDontSee('API route')->assertDontSee('tool calling');
    }

    public function test_connection_test_returns_inline_status_without_redirecting_to_scan(): void
    {
        $owner = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $owner->id, 'name' => 'hunter', 'model' => 'openai/hunter', 'api_base' => 'http://localhost:20128/v1', 'api_type' => 'chat_completions', 'api_key' => 'connection-secret']);
        Http::fakeSequence()
            ->push(['choices' => [['message' => ['content' => 'ok']]]], 200)
            ->push(['error' => ['message' => 'Invalid key connection-secret']], 401);
        $this->actingAs($owner)->postJson(route('profiles.test', $profile))->assertOk()->assertJsonPath('status', 'connected')->assertDontSee('connection-secret');
        $this->actingAs($owner)->postJson(route('profiles.test', $profile))->assertOk()->assertJsonPath('status', 'failed')->assertJsonPath('error', 'Invalid key [redacted]')->assertDontSee('connection-secret');
        $this->actingAs(User::factory()->create())->postJson(route('profiles.test', $profile))->assertNotFound();
    }

    public function test_source_repositories_and_credentials_in_url_are_rejected(): void
    {
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'local', 'model' => 'openai/local', 'api_type' => 'chat_completions']);
        foreach (['https://github.com/org/repository', 'https://user:password@lab.example.com'] as $target) {
            $this->actingAs($user)->post(route('scans.store'), ['target' => $target, 'mode' => 'quick', 'llm_profile_id' => $profile->id])->assertSessionHasErrors('target');
        }
        $this->assertDatabaseCount('scans', 0);
    }

    public function test_operator_cannot_use_another_users_profile(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $owner->id, 'name' => 'Owner model', 'model' => 'openai/owner', 'api_type' => 'chat_completions']);
        $this->actingAs($other)->post(route('scans.store'), ['target' => 'https://lab.example.com', 'mode' => 'quick', 'llm_profile_id' => $profile->id])->assertNotFound();
        $this->actingAs($other)->get(route('settings'))->assertOk()->assertDontSee('Owner model');
        $this->assertDatabaseCount('scans', 0);
    }

    public function test_scan_snapshots_profile_and_creates_history(): void
    {
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'Hunter', 'model' => 'openai/hunter', 'api_base' => 'http://localhost:20128/v1', 'api_type' => 'chat_completions', 'api_key' => 'private-key']);
        $response = $this->actingAs($user)->post(route('scans.store'), ['target' => 'https://lab.example.com', 'instruction' => 'Periksa kontrol akses.', 'mode' => 'standard', 'llm_profile_id' => $profile->id, 'max_budget' => 2]);
        $scan = Scan::firstOrFail();
        $response->assertRedirect(route('scans.show', $scan));
        $this->assertSame('queued', $scan->status);
        $this->assertSame('private-key', $scan->llm_snapshot['api_key']);
        $profile->update(['api_key' => 'rotated-key']);
        $this->assertSame('private-key', $scan->fresh()->llm_snapshot['api_key']);
    }

    public function test_context_mode_migration_preserves_existing_scans_and_is_repeatable(): void
    {
        $user = User::factory()->create();
        $scan = Scan::create(['user_id' => $user->id, 'kind' => 'scan', 'target' => 'https://lab.example', 'mode' => 'standard', 'status' => 'completed', 'llm_snapshot' => [], 'findings' => [['id' => 'preserved']]]);
        Schema::table('scans', function (Blueprint $table): void {
            $table->dropColumn('context_mode');
        });
        $migration = require database_path('migrations/2026_10_25_073805_add_context_mode_to_existing_scans_table.php');
        $migration->up();
        $this->assertFalse($scan->fresh()->context_mode);
        $this->assertSame([['id' => 'preserved']], $scan->fresh()->findings);
        $scan->update(['context_mode' => true]);
        $migration->up();
        $migration->down();
        $this->assertTrue($scan->fresh()->context_mode);
    }

    public function test_context_mode_selection_reaches_runner_without_changing_old_scans(): void
    {
        config(['pentesin.runner_token' => 'test-runner-token']);
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'Test', 'model' => 'openai/test', 'api_type' => 'chat_completions']);
        $this->actingAs($user)->post(route('scans.store'), ['target' => 'https://lab.example', 'mode' => 'standard', 'llm_profile_id' => $profile->id, 'context_mode' => '1'])->assertSessionHasNoErrors();
        $scan = Scan::firstOrFail();
        $this->assertTrue($scan->context_mode);
        $this->withToken('test-runner-token')->postJson(route('runner.claim'))->assertOk()->assertJsonPath('job.context_mode', true);
    }

    public function test_smart_recon_migration_preserves_existing_scans_and_is_repeatable(): void
    {
        $user = User::factory()->create();
        $scan = Scan::create(['user_id' => $user->id, 'kind' => 'scan', 'target' => 'https://lab.example', 'mode' => 'standard', 'status' => 'completed', 'llm_snapshot' => [], 'findings' => [['id' => 'preserved']]]);
        Schema::table('scans', function (Blueprint $table): void {
            $table->dropColumn('smart_recon');
        });
        $migration = require database_path('migrations/2026_11_03_080000_add_smart_recon_to_existing_scans_table.php');
        $migration->up();
        $this->assertFalse($scan->fresh()->smart_recon);
        $this->assertSame([['id' => 'preserved']], $scan->fresh()->findings);
        $scan->update(['smart_recon' => true]);
        $migration->up();
        $this->assertTrue($scan->fresh()->smart_recon);
    }

    public function test_smart_recon_selection_reaches_runner(): void
    {
        config(['pentesin.runner_token' => 'test-runner-token']);
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'Test', 'model' => 'openai/test', 'api_type' => 'chat_completions']);
        $this->actingAs($user)->post(route('scans.store'), [
            'target' => 'https://lab.example',
            'mode' => 'standard',
            'llm_profile_id' => $profile->id,
            'smart_recon' => '1',
        ])->assertSessionHasNoErrors();
        $scan = Scan::firstOrFail();
        $this->assertTrue($scan->smart_recon);
        $this->withToken('test-runner-token')->postJson(route('runner.claim'))->assertOk()->assertJsonPath('job.smart_recon', true);
    }

    public function test_internal_runner_requires_token_and_claims_one_job(): void
    {
        config(['pentesin.runner_token' => 'test-runner-token']);
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'Hunter', 'model' => 'openai/hunter', 'api_type' => 'chat_completions', 'api_key' => 'hidden']);
        $scan = Scan::create(['kind' => 'scan', 'target' => 'https://lab.example.com', 'instruction' => '', 'mode' => 'quick', 'status' => 'queued', 'user_id' => $user->id, 'llm_profile_id' => $profile->id, 'llm_snapshot' => $profile->runnerProfile(), 'findings' => []]);
        $this->postJson('/api/internal/runner/v1/claim')->assertUnauthorized();
        $claimed = $this->withToken('test-runner-token')->postJson('/api/internal/runner/v1/claim')->assertOk()->assertJsonPath('job.id', $scan->id)->assertJsonPath('job.profile.api_key', 'hidden');
        $this->withToken('test-runner-token')->postJson('/api/internal/runner/v1/claim')->assertJsonPath('job', null);
        $this->assertSame('running', $scan->fresh()->status);
        $this->assertNotEmpty($claimed->json('job.lease_token'));
    }

    public function test_expired_runner_lease_blocks_chat_and_marks_run_interrupted(): void
    {
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'Hunter', 'model' => 'openai/hunter', 'api_type' => 'chat_completions']);
        $scan = Scan::create(['kind' => 'scan', 'target' => 'https://lab.example', 'instruction' => '', 'mode' => 'quick', 'status' => 'running', 'user_id' => $user->id, 'llm_profile_id' => $profile->id, 'llm_snapshot' => $profile->runnerProfile(), 'findings' => [], 'lease_token' => 'expired-lease', 'lease_expires_at' => now()->subMinute()]);
        $this->actingAs($user)->post(route('scans.messages', $scan), ['agent_id' => 'root', 'message' => 'More tests'])->assertStatus(409);
        $this->actingAs($user)->get(route('scans.feed', $scan))->assertOk()->assertJsonPath('scan.status', 'interrupted');
        $this->assertDatabaseCount('scan_commands', 0);
    }

    public function test_scan_feed_cursor_does_not_skip_events_past_batch_limit(): void
    {
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'Feed test', 'model' => 'openai/test', 'api_type' => 'chat_completions']);
        $scan = Scan::create(['user_id' => $user->id, 'kind' => 'scan', 'target' => 'https://lab.example.com', 'instruction' => '', 'mode' => 'quick', 'status' => 'running', 'llm_profile_id' => $profile->id, 'llm_snapshot' => $profile->runnerProfile(), 'findings' => []]);
        foreach (range(1, 201) as $number) {
            $scan->events()->create(['source_id' => "event-{$number}", 'version' => 0, 'agent_id' => 'root', 'type' => 'message', 'data' => ['content' => "message {$number}"]]);
        }
        $first = $this->actingAs($user)->get(route('scans.feed', $scan))->assertOk();
        $this->assertCount(200, $first->json('events'));
        $this->assertSame(200, $first->json('cursor'));
        $second = $this->actingAs($user)->get(route('scans.feed', [$scan, 'after' => 200]))->assertOk();
        $this->assertCount(1, $second->json('events'));
        $this->assertSame(201, $second->json('events.0.id'));
        $this->assertSame(201, $second->json('cursor'));
    }

    public function test_terminal_runner_can_upload_allowlisted_artifact_but_only_owner_can_download(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $owner->id, 'name' => 'Artifacts', 'model' => 'openai/test', 'api_type' => 'chat_completions']);
        $scan = Scan::create(['user_id' => $owner->id, 'kind' => 'scan', 'target' => 'https://lab.example', 'instruction' => '', 'mode' => 'quick', 'status' => 'completed', 'llm_profile_id' => $profile->id, 'llm_snapshot' => $profile->runnerProfile(), 'findings' => [], 'lease_token' => 'terminal-lease', 'lease_expires_at' => now()->subMinute()]);
        config(['pentesin.runner_token' => 'test-runner-token']);
        $this->withToken('test-runner-token')->postJson("/api/internal/runner/v1/scans/{$scan->id}/artifacts/findings.sarif", ['lease_token' => 'terminal-lease', 'content_base64' => base64_encode('{"runs":[]}')])->assertOk();
        $this->withToken('test-runner-token')->postJson("/api/internal/runner/v1/scans/{$scan->id}/artifacts/findings.sarif", ['lease_token' => 'terminal-lease', 'content_base64' => base64_encode('{"runs":[{"replacement":true}]}')])->assertStatus(409);
        $this->assertSame(['findings.sarif'], $scan->fresh()->artifacts);
        $this->actingAs($other)->get(route('scans.artifacts', [$scan, 'findings.sarif']))->assertNotFound();
        $this->actingAs($owner)->get(route('scans.artifacts', [$scan, 'findings.sarif']))->assertOk()->assertHeader('cache-control', 'no-store, private');
        $this->actingAs($owner)->get(route('scans.artifacts', [$scan, '../.env']))->assertNotFound();
    }

    public function test_runner_heartbeat_persists_graph_transcript_and_enqueues_chat(): void
    {
        config(['pentesin.runner_token' => 'test-runner-token']);
        $user = User::factory()->create();
        $profile = LlmProfile::create(['user_id' => $user->id, 'name' => 'Hunter', 'model' => 'openai/hunter', 'api_type' => 'chat_completions', 'api_key' => 'echo-secret']);
        $scan = Scan::create(['user_id' => $user->id, 'kind' => 'scan', 'target' => 'https://lab.example.com', 'instruction' => '', 'mode' => 'quick', 'status' => 'running', 'llm_profile_id' => $profile->id, 'llm_snapshot' => $profile->runnerProfile(), 'findings' => [], 'lease_token' => 'lease-token', 'lease_expires_at' => now()->addMinute()]);
        $this->withToken('test-runner-token')->postJson("/api/internal/runner/v1/scans/{$scan->id}/heartbeat", [
            'lease_token' => 'lease-token', 'phase' => 'Recon', 'agents' => [['id' => 'root', 'parent_id' => null, 'name' => 'Root', 'status' => 'running']], 'events' => [], 'findings' => [],
        ])->assertOk();
        $this->actingAs($user)->post(route('scans.messages', $scan), ['agent_id' => 'root', 'message' => 'Periksa API lebih jauh.'])->assertStatus(202)->assertJsonPath('command.status', 'queued');
        $finding = ['id' => 'finding-1', 'severity' => 'high', 'title' => 'IDOR', 'description' => 'Endpoint exposes another record.'];
        $this->withToken('test-runner-token')->postJson("/api/internal/runner/v1/scans/{$scan->id}/heartbeat", [
            'lease_token' => 'lease-token', 'phase' => 'Recon', 'agents' => [['id' => 'root', 'parent_id' => null, 'name' => 'Root', 'status' => 'running']],
            'events' => [['source_id' => 'event-1', 'version' => 0, 'agent_id' => 'root', 'type' => 'tool', 'data' => ['tool_name' => 'http_request', 'status' => 'running']]], 'findings' => [$finding],
            'artifacts' => ['findings.sarif'],
        ])->assertOk()->assertJsonPath('commands.0.message', 'Periksa API lebih jauh.');
        $this->assertDatabaseHas('scan_events', ['source_id' => 'event-1', 'version' => 0]);
        $this->withToken('test-runner-token')->postJson("/api/internal/runner/v1/scans/{$scan->id}/heartbeat", [
            'lease_token' => 'lease-token', 'agents' => [['id' => 'root', 'parent_id' => null, 'name' => 'Root', 'status' => 'running']],
            'events' => [['source_id' => 'event-1', 'version' => 1, 'agent_id' => 'root', 'type' => 'tool', 'data' => ['tool_name' => 'http_request', 'status' => 'completed', 'result' => ['status_code' => 200], 'api_key' => 'echo-secret']]], 'findings' => [],
            'llm_usage' => ['requests' => 3, 'input_tokens' => 12000, 'output_tokens' => 3000, 'total_tokens' => 15000],
        ])->assertOk();
        $this->assertSame(15000, $scan->fresh()->total_tokens);
        $this->assertSame(15000, $scan->fresh()->llm_usage['total_tokens']);
        $event = $scan->events()->where('version', 1)->firstOrFail();
        $this->assertSame('[redacted]', $event->data['api_key']);
        $this->assertSame(2, $scan->events()->where('source_id', 'event-1')->count());
        $this->assertDatabaseHas('scan_agents', ['agent_id' => 'root']);
        $this->assertSame('finding-1', $scan->fresh()->findings[0]['id']);
        $this->assertSame(['findings.sarif'], $scan->fresh()->artifacts);
        $this->assertDatabaseHas('scan_agents', ['scan_id' => $scan->id, 'agent_id' => 'root']);
        $this->assertDatabaseHas('scan_events', ['scan_id' => $scan->id, 'source_id' => 'event-1']);
        $feed = $this->actingAs($user)->get(route('scans.feed', $scan))->assertOk()->assertJsonPath('agents.0.name', 'Root')->assertJsonPath('scan.artifacts', ['findings.sarif']);
        $feed->assertJsonPath('scan.total_tokens', 15000);
        $feed->assertJsonPath('cursor', $scan->events()->max('id'));
        $feed->assertJsonPath('events.0.version', 0);
        $this->assertSame('[redacted]', $scan->events()->where('version', 1)->firstOrFail()->data['api_key']);
        $this->assertNotSame('echo-secret', $scan->fresh()->getRawOriginal('llm_snapshot'));
        $this->assertStringNotContainsString('echo-secret', json_encode($event->data));

        $show = $this->actingAs($user)->get(route('scans.show', $scan))->assertOk();
        $show->assertSee('scan-tokens-badge');
        $show->assertSee('15.000');
        $show->assertSee('scan-tokens-in');
        $show->assertSee('scan-tokens-out');
        $show->assertSee('12.000');
        $show->assertSee('3.000');
        $show->assertSee('Klik untuk menyalin');
        $show->assertSee('actions-sub-row');
        $show->assertSee('actions-main-row');
        $show->assertDontSee('report-btn is-pdf', false);
        $show->assertDontSee('Laporan PDF');
        $show->assertDontSee('Vuln Report PDF');

        $scan->update(['status' => 'completed']);
        $completedShow = $this->actingAs($user)->get(route('scans.show', $scan))->assertOk();
        $completedShow->assertSee('report-btn is-pdf', false);
        $completedShow->assertSee('report-btn is-va', false);
        $this->assertGreaterThan(
            strpos($completedShow->getContent(), 'Laporan PDF'),
            strpos($completedShow->getContent(), 'actions-sub-row'),
            'Token breakdown row should render after the PDF report button.'
        );
    }

    public function test_report_synthesis_batches_three_findings_per_language_and_persists_only_after_all_requests_succeed(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $profile = LlmProfile::create([
            'user_id' => $user->id,
            'name' => 'Report writer',
            'model' => 'openai/report-model',
            'api_base' => 'https://llm.example/v1',
            'api_type' => 'chat_completions',
            'api_key' => 'report-secret',
        ]);
        $findings = array_map(fn (int $id): array => [
            'id' => "finding-{$id}",
            'title' => "Original title {$id}",
            'severity' => 'high',
            'description' => "Original description {$id}",
        ], range(1, 4));
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_profile_id' => $profile->id,
            'llm_snapshot' => $profile->runnerProfile(),
            'artifacts' => [],
            'findings' => $findings,
        ]);
        $path = "pentesin_runs/web-{$scan->id}/report_narratives.json";
        $makeNarratives = fn (array $items, string $language): array => array_map(
            fn (array $finding): array => [
                'finding_id' => $finding['id'],
                $language => [
                    'title' => "{$language} title {$finding['id']}",
                    'description' => "{$language} description {$finding['id']}",
                    'impact' => "{$language} impact {$finding['id']}",
                    'technical_analysis' => "{$language} analysis {$finding['id']}",
                    'remediation' => "{$language} remediation {$finding['id']}",
                ],
            ],
            $items,
        );
        $indonesianRows = $makeNarratives($findings, 'id');
        $englishRows = $makeNarratives($findings, 'en');

        Http::fakeSequence()
            ->push(['choices' => [['message' => ['content' => json_encode(['findings' => array_slice($indonesianRows, 0, 3)])]]]], 200)
            ->push(['choices' => [['message' => ['content' => json_encode(['findings' => array_slice($indonesianRows, 3)])]]]], 200)
            ->push(['choices' => [['message' => ['content' => json_encode(['findings' => array_slice($englishRows, 0, 3)])]]]], 200)
            ->push(['choices' => [['message' => ['content' => json_encode(['findings' => array_slice($englishRows, 3)])]]]], 200);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan))
            ->assertOk()
            ->assertJson(['success' => true, 'count' => 4]);

        Http::assertSentCount(4);
        Http::assertSentInOrder([
            fn ($request): bool => str_contains($request['messages'][1]['content'], 'Indonesian')
                && str_contains($request['messages'][1]['content'], 'finding-1')
                && str_contains($request['messages'][1]['content'], 'finding-3')
                && ! str_contains($request['messages'][1]['content'], 'finding-4'),
            fn ($request): bool => str_contains($request['messages'][1]['content'], 'Indonesian')
                && str_contains($request['messages'][1]['content'], 'finding-4')
                && ! str_contains($request['messages'][1]['content'], 'finding-1'),
            fn ($request): bool => str_contains($request['messages'][1]['content'], 'English')
                && str_contains($request['messages'][1]['content'], 'finding-1')
                && str_contains($request['messages'][1]['content'], 'finding-3')
                && ! str_contains($request['messages'][1]['content'], 'finding-4'),
            fn ($request): bool => str_contains($request['messages'][1]['content'], 'English')
                && str_contains($request['messages'][1]['content'], 'finding-4')
                && ! str_contains($request['messages'][1]['content'], 'finding-1'),
        ]);

        $stored = json_decode(Storage::disk('local')->get($path), true);
        $this->assertSame('en title finding-1', $stored['findings'][0]['en']['title']);
        $this->assertSame('id title finding-1', $stored['findings'][0]['id']['title']);
        $this->assertSame(4, count($stored['findings']));
        $this->assertContains('report_narratives.json', $scan->fresh()->artifacts);
    }

    public function test_report_synthesis_keeps_previous_file_when_second_language_request_fails(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $profile = LlmProfile::create([
            'user_id' => $user->id,
            'name' => 'Report writer',
            'model' => 'openai/report-model',
            'api_base' => 'https://llm.example/v1',
            'api_type' => 'chat_completions',
            'api_key' => 'report-secret',
        ]);
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_profile_id' => $profile->id,
            'llm_snapshot' => $profile->runnerProfile(),
            'artifacts' => ['report_narratives.json'],
            'findings' => [['id' => 'finding-1', 'title' => 'Original title', 'severity' => 'high']],
        ]);
        $path = "pentesin_runs/web-{$scan->id}/report_narratives.json";
        $previous = ['findings' => [['finding_id' => 'finding-1', 'en' => ['title' => 'Previous English'], 'id' => ['title' => 'Judul Sebelumnya']]]];
        Storage::disk('local')->put($path, json_encode($previous));
        $indonesianResponse = ['findings' => [[
            'finding_id' => 'finding-1',
            'id' => ['title' => 'Judul Indonesia', 'description' => 'Deskripsi', 'impact' => 'Dampak', 'technical_analysis' => 'Analisis', 'remediation' => 'Remediasi'],
        ]]];
        Http::fakeSequence()
            ->push(['choices' => [['message' => ['content' => json_encode($indonesianResponse)]]]], 200)
            ->push(['error' => ['message' => 'English synthesis failed']], 502);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan))
            ->assertStatus(502)
            ->assertJsonPath('success', false);

        Http::assertSentCount(2);
        Http::assertSentInOrder([
            fn ($request): bool => str_contains($request['messages'][1]['content'], 'Indonesian'),
            fn ($request): bool => str_contains($request['messages'][1]['content'], 'English'),
        ]);
        $this->assertSame($previous, json_decode(Storage::disk('local')->get($path), true));
        $this->assertSame(['report_narratives.json'], $scan->fresh()->artifacts);
    }

    public function test_report_synthesis_supports_single_finding_incremental_requests_and_merges_existing_narratives(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $profile = LlmProfile::create([
            'user_id' => $user->id,
            'name' => 'Report writer',
            'model' => 'openai/report-model',
            'api_base' => 'https://llm.example/v1',
            'api_type' => 'chat_completions',
            'api_key' => 'report-secret',
        ]);
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_profile_id' => $profile->id,
            'llm_snapshot' => $profile->runnerProfile(),
            'artifacts' => ['report_narratives.json'],
            'findings' => [
                ['id' => 'finding-1', 'title' => 'First', 'severity' => 'high'],
                ['id' => 'finding-2', 'title' => 'Second', 'severity' => 'medium'],
            ],
        ]);
        $path = "pentesin_runs/web-{$scan->id}/report_narratives.json";
        Storage::disk('local')->put($path, json_encode([
            'findings' => [[
                'finding_id' => 'finding-2',
                'en' => ['title' => 'Keep EN 2', 'description' => 'Desc 2', 'impact' => 'Imp 2', 'technical_analysis' => 'Tech 2', 'remediation' => 'Fix 2'],
                'id' => ['title' => 'Simpan ID 2', 'description' => 'Desk 2', 'impact' => 'Dampak 2', 'technical_analysis' => 'Teknis 2', 'remediation' => 'Perbaikan 2'],
            ]],
        ]));

        Http::fakeSequence()
            ->push(['choices' => [['message' => ['content' => json_encode(['findings' => [[
                'finding_id' => 'finding-1',
                'id' => ['title' => 'Judul Baru 1', 'description' => 'Desk Baru 1', 'impact' => 'Dampak 1', 'technical_analysis' => 'Teknis 1', 'remediation' => 'Solusi 1'],
            ]]])]]]], 200)
            ->push(['choices' => [['message' => ['content' => json_encode(['findings' => [[
                'finding_id' => 'finding-1',
                'en' => ['title' => 'New Title 1', 'description' => 'New Desc 1', 'impact' => 'Impact 1', 'technical_analysis' => 'Tech 1', 'remediation' => 'Fix 1'],
            ]]])]]]], 200);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan), ['finding_ids' => ['finding-1'], 'language' => 'id'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan), ['finding_ids' => ['finding-1'], 'language' => 'en'])
            ->assertOk()
            ->assertJson(['success' => true]);

        Http::assertSentCount(2);
        $stored = json_decode(Storage::disk('local')->get($path), true);
        $byId = collect($stored['findings'])->keyBy('finding_id');
        $this->assertSame('Judul Baru 1', $byId['finding-1']['id']['title']);
        $this->assertSame('New Title 1', $byId['finding-1']['en']['title']);
        $this->assertSame('Keep EN 2', $byId['finding-2']['en']['title']);
    }

    public function test_report_synthesis_falls_back_to_other_user_llm_profile_and_handles_think_tags(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $broken = LlmProfile::create([
            'user_id' => $user->id,
            'name' => 'Dead Tunnel',
            'model' => 'openai/broken-model',
            'api_base' => 'https://dead.example/v1',
            'api_type' => 'chat_completions',
            'api_key' => 'dead-key',
        ]);
        LlmProfile::create([
            'user_id' => $user->id,
            'name' => 'Healthy Backup',
            'model' => 'openai/healthy-model',
            'api_base' => 'https://healthy.example/v1',
            'api_type' => 'chat_completions',
            'api_key' => 'healthy-key',
        ]);
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_profile_id' => $broken->id,
            'llm_snapshot' => $broken->runnerProfile(),
            'artifacts' => [],
            'findings' => [['id' => 'finding-1', 'title' => 'Original', 'severity' => 'high']],
        ]);

        $thinkWrapped = "<think>reasoning here</think>\nHere is the JSON:\n```json\n".json_encode(['findings' => [[
            'finding_id' => 'finding-1',
            'id' => ['title' => 'Judul ID', 'description' => 'Desk ID', 'impact' => 'Dampak ID', 'technical_analysis' => 'Teknis ID', 'remediation_steps' => 'Langkah ID'],
        ]]])."\n```";

        Http::fake([
            'https://dead.example/*' => Http::response(['error' => ['message' => 'Origin DNS error']], 530),
            'https://healthy.example/*' => Http::response(['choices' => [['message' => ['content' => $thinkWrapped]]]], 200),
        ]);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan), ['finding_ids' => ['finding-1'], 'language' => 'id'])
            ->assertOk()
            ->assertJson(['success' => true, 'count' => 1]);

        $path = "pentesin_runs/web-{$scan->id}/report_narratives.json";
        $stored = json_decode(Storage::disk('local')->get($path), true);
        $this->assertSame('Langkah ID', $stored['findings'][0]['id']['remediation']);
    }

    public function test_report_synthesis_async_mode_returns_202_and_status_endpoint_reports_completion_and_failure(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $profile = LlmProfile::create([
            'user_id' => $user->id,
            'name' => 'Async Writer',
            'model' => 'openai/async-model',
            'api_base' => 'https://async.example/v1',
            'api_type' => 'chat_completions',
            'api_key' => 'async-key',
        ]);
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_profile_id' => $profile->id,
            'llm_snapshot' => $profile->runnerProfile(),
            'artifacts' => [],
            'findings' => [['id' => 'finding-1', 'title' => 'Async Finding', 'severity' => 'high']],
        ]);

        Http::fakeSequence()
            ->push(['choices' => [['message' => ['content' => json_encode(['findings' => [[
                'finding_id' => 'finding-1',
                'id' => ['title' => 'Async ID', 'description' => 'Desc', 'impact' => 'Imp', 'technical_analysis' => 'Tech', 'remediation' => 'Fix'],
            ]]])]]]], 200)
            ->push(['error' => ['message' => 'Upstream down']], 502);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan), ['finding_ids' => ['finding-1'], 'language' => 'id', 'async' => true])
            ->assertStatus(202)
            ->assertJson(['success' => true, 'pending' => true, 'job_key' => 'finding-1:id']);

        $this->actingAs($user)
            ->getJson(route('scans.report.synthesize.status', ['scan' => $scan, 'finding_id' => 'finding-1', 'language' => 'id']))
            ->assertOk()
            ->assertJson(['state' => 'completed', 'success' => true, 'count' => 1]);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan), ['finding_ids' => ['finding-1'], 'language' => 'en', 'async' => true])
            ->assertStatus(202);

        $this->actingAs($user)
            ->getJson(route('scans.report.synthesize.status', ['scan' => $scan, 'finding_id' => 'finding-1', 'language' => 'en']))
            ->assertOk()
            ->assertJson(['state' => 'failed', 'success' => false]);
    }

    public function test_report_synthesis_handles_sse_stream_chunks_and_exposes_completed_keys_for_resume(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $profile = LlmProfile::create([
            'user_id' => $user->id,
            'name' => 'Stream Writer',
            'model' => 'openai/stream-model',
            'api_base' => 'https://stream.example/v1',
            'api_type' => 'chat_completions',
            'api_key' => 'stream-key',
        ]);
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_profile_id' => $profile->id,
            'llm_snapshot' => $profile->runnerProfile(),
            'artifacts' => [],
            'findings' => [
                ['id' => 'finding-1', 'title' => 'First', 'severity' => 'high'],
                ['id' => 'finding-2', 'title' => 'Second', 'severity' => 'medium'],
            ],
        ]);

        $jsonPayload = json_encode(['findings' => [[
            'finding_id' => 'finding-1',
            'id' => ['title' => 'Stream ID', 'description' => 'Desc SSE', 'impact' => 'Imp', 'technical_analysis' => 'Tech', 'remediation' => 'Fix'],
        ]]]);
        $half = (int) floor(strlen($jsonPayload) / 2);
        $sseBody = 'data: '.json_encode(['choices' => [['delta' => ['content' => substr($jsonPayload, 0, $half)]]]])."\n\n"
            .'data: '.json_encode(['choices' => [['delta' => ['content' => substr($jsonPayload, $half)], 'finish_reason' => 'stop']]])."\n\n"
            ."data: [DONE]\n\n";

        Http::fake([
            'https://stream.example/*' => Http::response($sseBody, 200, ['Content-Type' => 'text/event-stream']),
        ]);

        $this->actingAs($user)
            ->postJson(route('scans.report.synthesize', $scan), ['finding_ids' => ['finding-1'], 'language' => 'id'])
            ->assertOk()
            ->assertJson(['success' => true, 'count' => 1]);

        $reportRes = $this->actingAs($user)
            ->get(route('scans.report', [$scan, 'lang' => 'id']))
            ->assertOk();
        $reportRes->assertSee('finding-1:id', false);
    }

    public function test_user_can_view_scan_report_in_id_and_en(): void
    {
        $user = User::factory()->create();
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://target.local',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_snapshot' => [],
            'artifacts' => ['vulnerabilities.json', 'penetration_test_report.md'],
            'findings' => [
                ['id' => 'vuln-2', 'title' => 'Medium Risk Issue', 'severity' => 'medium', 'cvss' => 5.4],
                ['id' => 'vuln-1', 'title' => 'Critical Remote Code Execution', 'severity' => 'critical', 'cvss' => 9.8],
            ],
        ]);

        // Indonesian report
        $resId = $this->actingAs($user)->get(route('scans.report', [$scan, 'lang' => 'id']))->assertOk();
        $resId->assertSee('Laporan Pengujian Penetrasi');
        $resId->assertSee('Critical Remote Code Execution');
        $resId->assertSee('Tingkat Risiko Kritis');
        $resId->assertSee('Standar Pembobotan & Skala Keparahan Kerentanan (CVSS v3.1)');
        $resId->assertSee('Kriteria Eksploitasi & Dampak');

        // English report
        $resEn = $this->actingAs($user)->get(route('scans.report', [$scan, 'lang' => 'en']))->assertOk();
        $resEn->assertSee('Security Assessment Report');
        $resEn->assertSee('Critical Remote Code Execution');
        $resEn->assertSee('Critical Risk Posture');
        $resEn->assertSee('Vulnerability Severity Rating Standard (CVSS v3.1)');
        $resEn->assertSee('Exploitation & Impact Criteria');

        // Other user is forbidden (404)
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)->get(route('scans.report', $scan))->assertNotFound();
    }

    public function test_scan_page_renders_pdf_report_button(): void
    {
        $user = User::factory()->create();
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://target.local',
            'mode' => 'standard',
            'status' => 'completed',
            'llm_snapshot' => [],
            'artifacts' => ['penetration_test_report.md', 'vulnerabilities.json'],
            'findings' => [
                ['id' => 'vuln-1', 'title' => 'SQL Injection', 'severity' => 'critical'],
            ],
        ]);

        $response = $this->actingAs($user)->get(route('scans.show', $scan))->assertOk();
        $response->assertDontSee('penetration_test_report.md');
        $response->assertDontSee('vulnerabilities.json');
        $response->assertSee('Laporan PDF');
        $response->assertSee('Vuln Report PDF');
        $response->assertSee(route('scans.report', $scan));
        $response->assertSee(route('scans.va-report', $scan));

        foreach (['queued', 'running'] as $activeStatus) {
            $activeScan = Scan::create([
                'user_id' => $user->id,
                'kind' => 'scan',
                'target' => 'https://active.local',
                'mode' => 'standard',
                'status' => $activeStatus,
                'llm_snapshot' => [],
                'artifacts' => ['coverage.json'],
                'findings' => [['id' => 'vuln-1', 'title' => 'Partial Finding', 'severity' => 'low']],
            ]);

            $activeResponse = $this->actingAs($user)->get(route('scans.show', $activeScan))->assertOk();
            $activeResponse->assertDontSee('Laporan PDF');
            $activeResponse->assertDontSee('Vuln Report PDF');
        }
    }

    public function test_scan_detail_displays_context_mode_and_smart_recon_meta_chips(): void
    {
        $user = User::factory()->create();
        $scan = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example.com',
            'mode' => 'deep',
            'status' => 'running',
            'context_mode' => true,
            'smart_recon' => true,
            'llm_snapshot' => [],
            'findings' => [],
        ]);

        $response = $this->actingAs($user)->get(route('scans.show', $scan))->assertOk();
        $response->assertSee('Mendalam');
        $response->assertSee('Context Mode dipilih');
        $response->assertSee('Smart Recon');

        $scanPlain = Scan::create([
            'user_id' => $user->id,
            'kind' => 'scan',
            'target' => 'https://lab.example.com',
            'mode' => 'standard',
            'status' => 'running',
            'context_mode' => false,
            'smart_recon' => false,
            'llm_snapshot' => [],
            'findings' => [],
        ]);

        $responsePlain = $this->actingAs($user)->get(route('scans.show', $scanPlain))->assertOk();
        $responsePlain->assertSee('Standar');
        $responsePlain->assertDontSee('Context Mode');
        $responsePlain->assertDontSee('Smart Recon');
    }
}
