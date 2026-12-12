<?php

namespace App\Domains\Audit\Http\Controllers;

use App\Domains\Audit\Models\SystemSetting;
use App\Domains\Audit\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemSettingController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(): JsonResponse
    {
        $settings = SystemSetting::query()
            ->orderBy('group_key')
            ->orderBy('setting_key')
            ->get();

        return response()->json(['data' => $settings]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'group_key' => ['required', 'string', 'max:60'],
            'setting_key' => ['required', 'string', 'max:80'],
            'value_json' => ['required', 'array'],
        ]);

        $existing = SystemSetting::query()
            ->where('group_key', $validated['group_key'])
            ->where('setting_key', $validated['setting_key'])
            ->first();

        $oldValues = $existing?->value_json;

        $setting = SystemSetting::query()->updateOrCreate(
            [
                'group_key' => $validated['group_key'],
                'setting_key' => $validated['setting_key'],
            ],
            [
                'value_json' => $validated['value_json'],
                'updated_by' => $request->user()->id,
            ],
        );

        $this->auditLogger->record(
            eventType: 'setting.updated',
            auditable: $setting,
            oldValues: $oldValues,
            newValues: $setting->value_json,
            request: $request,
        );

        return response()->json(['data' => $setting]);
    }
}
