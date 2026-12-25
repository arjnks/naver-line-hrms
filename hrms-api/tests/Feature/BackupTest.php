<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\Role;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class]);
    }

    public function test_non_admin_cannot_access_backups(): void
    {
        foreach ([Role::HR_MANAGER, Role::ACCOUNTANT, Role::EMPLOYEE] as $roleName) {
            $user = User::factory()->withRole($roleName)->create();
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/backup/status')->assertForbidden();
            $this->get('/api/v1/backup/download', ['Accept' => 'application/json'])->assertForbidden();
            $this->postJson('/api/v1/backup/token')->assertForbidden();
            $this->postJson('/api/v1/backup/summarize')->assertForbidden();
        }
    }

    public function test_admin_can_download_valid_zip_backup_without_secrets(): void
    {
        Storage::fake('private_documents');
        Storage::disk('private_documents')->put('emp-1/passport.txt', 'sample passport bytes');

        $admin = User::factory()->withRole(Role::ADMIN)->create();
        Sanctum::actingAs($admin);

        // Initially overdue / never backed up
        $this->getJson('/api/v1/backup/status')
            ->assertOk()
            ->assertJsonPath('data.is_overdue', true)
            ->assertJsonPath('data.last_backup_at_utc', null);

        $tokenRes = $this->postJson('/api/v1/backup/token')->assertOk();
        $this->assertNotEmpty($tokenRes->json('data.token'));

        $response = $this->get('/api/v1/backup/download');
        $response->assertOk();
        $this->assertStringContainsString('application/zip', (string) $response->headers->get('Content-Type'));

        $zipPath = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);

        $this->assertNotFalse($zip->locateName('manifest.json'));
        $this->assertNotFalse($zip->locateName('database/employees.json'));
        $this->assertNotFalse($zip->locateName('database/users.json'));
        $this->assertFalse($zip->locateName('database/personal_access_tokens.json'));
        $this->assertNotFalse($zip->locateName('documents/emp-1/passport.txt'));

        $usersJson = json_decode((string) $zip->getFromName('database/users.json'), true);
        $this->assertIsArray($usersJson);
        $this->assertArrayNotHasKey('password', $usersJson[0]);
        $this->assertArrayNotHasKey('remember_token', $usersJson[0]);
        $zip->close();

        $this->getJson('/api/v1/backup/status')
            ->assertOk()
            ->assertJsonPath('data.is_overdue', false)
            ->assertJsonPath('data.last_backup_documents_count', 1);

        $this->assertDatabaseHas('audit_logs', ['event_type' => 'backup.downloaded']);

        // Admin can upload the backup ZIP to summarize what happened (read-only)
        $uploadedZip = new UploadedFile($zipPath, 'test-backup.zip', 'application/zip', null, true);
        $this->post('/api/v1/backup/summarize', ['file' => $uploadedZip], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.totals.documents', 1)
            ->assertJsonPath('data.security.users_total', 1)
            ->assertJsonStructure([
                'data' => [
                    'manifest',
                    'totals',
                    'employees',
                    'attendance',
                    'leave',
                    'payroll',
                    'loans_and_exit',
                    'security' => ['top_events', 'recent_activity'],
                    'documents',
                    'table_comparison',
                ],
            ]);

        $this->assertDatabaseHas('audit_logs', ['event_type' => 'backup.inspected']);

        // Non-HRMS ZIP fails cleanly with 422
        $badZipPath = tempnam(sys_get_temp_dir(), 'bad_zip_').'.zip';
        $badZip = new ZipArchive();
        $badZip->open($badZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $badZip->addFromString('hello.txt', 'not a backup');
        $badZip->close();
        $badUpload = new UploadedFile($badZipPath, 'random.zip', 'application/zip', null, true);
        $this->post('/api/v1/backup/summarize', ['file' => $badUpload], ['Accept' => 'application/json'])
            ->assertStatus(422);
        @unlink($badZipPath);
    }
}
