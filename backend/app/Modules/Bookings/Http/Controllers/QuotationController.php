<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Http\Requests\QuotationRequest;
use App\Modules\Bookings\Http\Resources\QuotationResource;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Services\QuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuotationController extends Controller
{
    public function __construct(private readonly QuotationService $quotations) {}

    public function store(QuotationRequest $request, Booking $booking): JsonResponse
    {
        return (new QuotationResource($this->quotations->create($booking, $request->validated(), $request->user())))->response()->setStatusCode(201);
    }

    public function update(QuotationRequest $request, Quotation $quotation): QuotationResource
    {
        return new QuotationResource($this->quotations->update($quotation, $request->validated()));
    }

    public function destroy(Quotation $quotation): JsonResponse
    {
        $this->quotations->delete($quotation);

        return response()->json(['message' => 'Quotation deleted.']);
    }

    public function send(Request $request, Quotation $quotation): QuotationResource
    {
        return new QuotationResource($this->quotations->send($quotation, $request->user())->load('items'));
    }

    /** Staff record an answer the customer gave by phone or in person. */
    public function respond(Request $request, Quotation $quotation): QuotationResource
    {
        $data = $request->validate(['accept' => ['required', 'boolean'], 'note' => ['required', 'string', 'max:1000']]);

        return new QuotationResource($this->quotations->respond($quotation, $data['accept'], $data['note'], $request->user(), 'staff')->load('items'));
    }
}
