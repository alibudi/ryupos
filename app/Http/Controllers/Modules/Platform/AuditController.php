<?php

namespace App\Http\Controllers\Modules\Platform;

use App\Http\Controllers\Controller;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/Audit/Index', [
            'events' => PlatformAuditEvent::query()
                ->with('actor:id,name,email')
                ->latest('id')
                ->paginate(50)
                ->through(fn (PlatformAuditEvent $event): array => [
                    'id' => $event->getKey(),
                    'type' => $event->event_type,
                    'subject' => class_basename($event->subject_type).':'.$event->subject_id,
                    'actor' => $event->actor?->name,
                    'before' => $event->before_values,
                    'after' => $event->after_values,
                    'reason' => $event->reason,
                    'createdAt' => $event->created_at?->toIso8601String(),
                ]),
        ]);
    }
}
