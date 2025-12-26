<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\RoadHazardHistory;
use Illuminate\Http\Request;

class DeviceHazardHistoryController extends Controller
{
    public function __invoke(Request $request)
    {
        /** @var Device|null $device */
        $device = $request->user(); // or auth('device')->user()

        if (! $device instanceof Device) {
            return response()->json([
                'message' => 'Unauthenticated device.',
            ], 401);
        }

        $perPage = min((int) $request->query('per_page', 20), 50);

        $query = RoadHazardHistory::query()
            ->with([
                'category:id,slug,name_en,name_fr,name_ar,icon',
                'hazard' => function ($q) {
                    $q->select(
                        'id',
                        'road_hazard_category_id',
                        'device_id',
                        'severity',
                        'note',
                        'lat',
                        'lng',
                        'upvotes',
                        'downvotes',
                        'reports_count',
                        'last_reported_at',
                        'is_active'
                    )->with('category:id,slug,name_en,name_fr,name_ar,icon');
                },
            ])
            ->where('device_id', $device->id)
            ->orderByDesc('created_at');

        $paginator = $query->paginate($perPage);

        // Shape the response a bit so frontend is pleasant
        $data = $paginator->getCollection()->map(function (RoadHazardHistory $h) {
            return [
                'id' => $h->id,
                'hazard_id' => $h->road_hazard_id,
                'category' => $h->category ? [
                    'id' => $h->category->id,
                    'slug' => $h->category->slug,
                    'name_en' => $h->category->name_en,
                    'name_fr' => $h->category->name_fr,
                    'name_ar' => $h->category->name_ar,
                    'icon' => $h->category->icon,
                ] : null,
                'severity' => (int) $h->severity,
                'note' => $h->note,
                'lat' => (float) $h->lat,
                'lng' => (float) $h->lng,
                'created_at' => $h->created_at?->toIso8601String(),

                // canonical hazard snapshot
                'hazard' => $h->hazard ? [
                    'id' => $h->hazard->id,
                    'category' => $h->hazard->category ? [
                        'id' => $h->hazard->category->id,
                        'slug' => $h->hazard->category->slug,
                        'name_en' => $h->hazard->category->name_en,
                        'name_fr' => $h->hazard->category->name_fr,
                        'name_ar' => $h->hazard->category->name_ar,
                        'icon' => $h->hazard->category->icon,
                    ] : null,
                    'severity' => (int) $h->hazard->severity,
                    'note' => $h->hazard->note,
                    'lat' => (float) $h->hazard->lat,
                    'lng' => (float) $h->hazard->lng,
                    'upvotes' => (int) $h->hazard->upvotes,
                    'downvotes' => (int) $h->hazard->downvotes,
                    'reports_count' => (int) $h->hazard->reports_count,
                    'last_reported_at' => $h->hazard->last_reported_at?->toIso8601String(),
                    'is_active' => (bool) $h->hazard->is_active,
                ] : null,
            ];
        });

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'next_page' => $paginator->currentPage() < $paginator->lastPage()
                    ? $paginator->currentPage() + 1
                    : null,
            ],
        ]);
    }
}
