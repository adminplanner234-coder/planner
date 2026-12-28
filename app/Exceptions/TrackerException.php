<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A message for the person using the tracker, like "Enter the indicator name."
 * The screens show it in the form or as a red toast.
 */
class TrackerException extends Exception
{
    /**
     * @param  array<string, mixed>  $details  sent along with the message, e.g. which box in a form to fix
     */
    public function __construct(string $message, private int $status = 422, private array $details = [])
    {
        parent::__construct($message);
    }

    /**
     * Render the exception as an HTTP response.
     */
    public function render(Request $request): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()] + $this->details, $this->status);
    }
}
