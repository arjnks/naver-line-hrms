<?php

namespace App\Domains\Audit\Http\Controllers;

use App\Domains\Audit\Services\BackupService;
use App\Domains\Identity\Models\Role;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class BackupController extends Controller
{
    public function __construct(private readonly BackupService $backupService) {}

    public function status(Request $request): JsonResponse
    {
        if (! $request->user()?->isRole(Role::ADMIN)) {
            return response()->json(['message' => 'Only Admin can access system backups.'], Response::HTTP_FORBIDDEN);
        }

        return response()->json(['data' => $this->backupService->getStatus()]);
    }

    public function download(Request $request): BinaryFileResponse|JsonResponse
    {
        if (! $request->user()?->isRole(Role::ADMIN)) {
            return response()->json(['message' => 'Only Admin can download system backups.'], Response::HTTP_FORBIDDEN);
        }

        $archive = $this->backupService->buildZipArchive($request->user());

        return response()->download($archive['path'], $archive['filename'], [
            'Content-Type' => 'application/zip',
            'X-Backup-Filename' => $archive['filename'],
            'X-Backup-Tables' => (string) count($archive['table_counts']),
            'X-Backup-Documents' => (string) $archive['documents_count'],
        ])->deleteFileAfterSend(true);
    }

    public function issueToken(Request $request): JsonResponse
    {
        if (! $request->user()?->isRole(Role::ADMIN)) {
            return response()->json(['message' => 'Only Admin can generate backup tokens.'], Response::HTTP_FORBIDDEN);
        }

        $token = $this->backupService->issueBackupToken($request->user());

        return response()->json([
            'data' => [
                'token' => $token,
                'token_name' => 'hrms-weekly-backup',
            ],
        ]);
    }

    public function summarize(Request $request): JsonResponse
    {
        if (! $request->user()?->isRole(Role::ADMIN)) {
            return response()->json(['message' => 'Only Admin can inspect system backups.'], Response::HTTP_FORBIDDEN);
        }

        $request->validate([
            'file' => ['required', 'file', 'mimes:zip', 'max:51200'],
        ]);

        $summary = $this->backupService->summarizeZipArchive($request->file('file'), $request->user());

        return response()->json(['data' => $summary]);
    }
}
