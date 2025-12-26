<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoadHazardCategory;
use Illuminate\Http\Request;

class TaxonomyController extends Controller
{
    /**
     * GET /api/v1/taxonomy/road-hazard-categories
     *
     * Query params:
     *  - lang=en|fr|ar (default: en)
     *  - active_only=bool (default: true)
     *  - fields=comma separated list of:
     *      id, slug, label, icon, raw_names
     *
     * Examples:
     *  /taxonomy/road-hazard-categories
     *  /taxonomy/road-hazard-categories?lang=fr
     *  /taxonomy/road-hazard-categories?lang=ar&fields=id,slug,label
     */
    public function roadHazardCategories(Request $request)
    {
        // 1) Language selection
        $lang = $request->get('lang', 'en');
        if (!in_array($lang, ['en', 'fr', 'ar'], true)) {
            $lang = 'en';
        }

        $labelField = 'name_' . $lang;

        // 2) Active filter
        $activeOnly = $request->has('active_only')
            ? filter_var($request->get('active_only'), FILTER_VALIDATE_BOOLEAN)
            : true;

        $query = RoadHazardCategory::query();

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        $categories = $query
            ->orderBy('name_en')   // stable order
            ->get();

        // 3) Fields to include
        // Default fields if none specified
        $requestedFields = $request->get('fields');

        if ($requestedFields) {
            $fields = array_filter(array_map('trim', explode(',', $requestedFields)));
        } else {
            // default minimal: id, slug, label, icon
            $fields = ['id', 'slug', 'label', 'icon'];
        }

        $includeId    = in_array('id', $fields, true);
        $includeSlug  = in_array('slug', $fields, true);
        $includeLabel = in_array('label', $fields, true);
        $includeIcon  = in_array('icon', $fields, true);
        $includeRaw   = in_array('raw_names', $fields, true); // full multilingual payload

        // 4) Shape the response
        $data = $categories->map(function (RoadHazardCategory $cat) use (
            $includeId,
            $includeSlug,
            $includeLabel,
            $includeIcon,
            $includeRaw,
            $labelField
        ) {
            $item = [];

            if ($includeId) {
                $item['id'] = $cat->id;
            }

            if ($includeSlug) {
                $item['slug'] = $cat->slug;
            }

            if ($includeLabel) {
                $item['label'] = $cat->{$labelField} ?? $cat->name_en;
            }

            if ($includeIcon) {
                $item['icon'] = $cat->icon;
            }

            if ($includeRaw) {
                $item['names'] = [
                    'en' => $cat->name_en,
                    'fr' => $cat->name_fr,
                    'ar' => $cat->name_ar,
                ];
            }

            return $item;
        })->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'lang'        => $lang,
                'active_only' => $activeOnly,
                'fields'      => $fields,
            ],
        ]);
    }
}
