<?php

namespace App\Modules\Visa\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Visa\Http\Requests\VisaServiceRequest;
use App\Modules\Visa\Http\Resources\VisaServiceResource;
use App\Modules\Visa\Models\VisaService;
use App\Modules\Visa\Services\VisaServiceManager;
use App\Modules\Visa\Support\VisaCatalog;
use App\Modules\Visa\Support\VisaStatus;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Staff management of the agency's visa assistance services. */
class VisaServiceController extends Controller
{
    public function __construct(private readonly VisaServiceManager $manager) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = VisaService::query()->withCount('applications');
        foreach (['status', 'country_code', 'visa_category'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        return VisaServiceResource::collection(ListQuery::paginate($query, $request,
            searchable: ['name', 'slug'],
            sortable: ['name', 'country_code', 'created_at', 'updated_at', 'sort_order'],
            defaultSort: '-updated_at',
        ));
    }

    public function show(VisaService $visaService): VisaServiceResource
    {
        return new VisaServiceResource($visaService->loadCount('applications'));
    }

    public function store(VisaServiceRequest $request): JsonResponse
    {
        return (new VisaServiceResource($this->manager->save(null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(VisaServiceRequest $request, VisaService $visaService): VisaServiceResource
    {
        return new VisaServiceResource($this->manager->save($visaService, $request->validated()));
    }

    public function destroy(VisaService $visaService): JsonResponse
    {
        $this->manager->delete($visaService);

        return response()->json(['message' => 'Visa service deleted.']);
    }

    /** Vocabularies for the editors and filters. */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'categories' => VisaCatalog::CATEGORIES,
            'entry_types' => VisaCatalog::ENTRY_TYPES,
            'statuses' => VisaStatus::LABELS,
            'transitions' => VisaStatus::TRANSITIONS,
            'note_required' => VisaStatus::NOTE_REQUIRED,
            'document_types' => VisaCatalog::DOCUMENT_MIMES,
            'document_max_kb' => (int) config('platform.uploads.document_max_kb'),
            'max_documents' => VisaCatalog::MAX_DOCUMENTS,
            'disclaimer' => VisaCatalog::DISCLAIMER,
            'requirement_kinds' => VisaCatalog::REQUIREMENT_KINDS,
            'common_requirements' => VisaCatalog::COMMON_REQUIREMENTS,
        ]]);
    }
}
