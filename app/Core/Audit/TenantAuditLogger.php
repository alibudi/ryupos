<?php

namespace App\Core\Audit;

use App\Core\Audit\Enums\TenantAuditEventName;
use App\Models\Core\Audit\Models\TenantAuditEvent;
use App\Models\Core\Tenancy\Models\TenantMembership;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class TenantAuditLogger
{
    /** @var array<int, string> */
    private const array FORBIDDEN_KEY_FRAGMENTS = [
        'token',
        'password',
        'secret',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'session',
        'credential',
    ];

    private const int MAX_METADATA_BYTES = 4096;

    /**
     * @param  array<string, mixed>|null  $beforeValues
     * @param  array<string, mixed>|null  $afterValues
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        int $tenantId,
        TenantAuditEventName $event,
        string $subjectType,
        int $subjectId,
        ?int $actorUserId = null,
        ?int $actorMembershipId = null,
        ?string $description = null,
        ?array $beforeValues = null,
        ?array $afterValues = null,
        ?array $metadata = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ?TenantAuditEvent {
        if (! Schema::hasTable('tenant_audit_events')) {
            return null;
        }

        if ($actorMembershipId !== null) {
            $membershipTenantId = TenantMembership::query()
                ->whereKey($actorMembershipId)
                ->value('tenant_id');

            if ($membershipTenantId === null || (int) $membershipTenantId !== $tenantId) {
                throw new InvalidArgumentException('Audit actor membership does not belong to the target tenant.');
            }
        }

        $now = now();

        return TenantAuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'actor_user_id' => $actorUserId,
            'actor_membership_id' => $actorMembershipId,
            'event_name' => $event->value,
            'subject_type' => Str::limit($subjectType, 100, ''),
            'subject_id' => $subjectId,
            'description' => $description === null ? null : Str::limit($description, 255, ''),
            'before_values' => $this->sanitize($beforeValues),
            'after_values' => $this->sanitize($afterValues),
            'metadata' => $this->sanitize($metadata),
            'ip_address' => $ipAddress === null ? null : Str::limit($ipAddress, 45, ''),
            'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 255, ''),
            'occurred_at' => $now,
            'created_at' => $now,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $clean = [];
        foreach ($values as $key => $value) {
            $normalizedKey = Str::lower((string) $key);
            if (Str::contains($normalizedKey, self::FORBIDDEN_KEY_FRAGMENTS)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitize($value);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            }
        }

        $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE);
        if ($encoded !== false && strlen($encoded) > self::MAX_METADATA_BYTES) {
            return ['_truncated' => true];
        }

        return $clean;
    }
}

