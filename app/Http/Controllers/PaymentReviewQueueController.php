<?php

namespace App\Http\Controllers;

use App\Services\PaymentReviewListService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentReviewQueueController extends Controller
{
    public function __invoke(Request $request, PaymentReviewListService $reviews): View
    {
        return view('payment-review.index', $reviews->viewData($request));
    }

    public function teacherOptions(Request $request, PaymentReviewListService $reviews): JsonResponse
    {
        return response()->json(['teachers' => $reviews->teacherOptions($request)]);
    }
}
