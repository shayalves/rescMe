<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMessageRequest;
use App\Http\Requests\UpdateMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MessageController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $request->user()->messages()->with('contacts')->latest();

        $messages = $request->has('page') || $request->has('per_page')
            ? $query->paginate($request->integer('per_page', 15))
            : $query->get();

        return MessageResource::collection($messages);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreMessageRequest $request): JsonResponse
    {
        $message = $request->user()->messages()->create($request->safe()->except('contact_ids'));
        $message->contacts()->sync($request->validated('contact_ids', []));

        return (new MessageResource($message->load('contacts')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Message $message): MessageResource
    {
        $message = $request->user()->messages()
            ->with(['contacts', 'deliveries'])
            ->findOrFail($message->getKey());

        return new MessageResource($message);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateMessageRequest $request, Message $message): MessageResource
    {
        Log::info('Updating message', [
            'user_id' => $request->user()->id,
            'message_id' => $message->getKey(),
            'input' => $request->all(),
        ]);
        $message = DB::transaction(function () use ($request, $message): Message {
            $message = $request->user()->messages()->lockForUpdate()->findOrFail($message->getKey());
            abort_unless($message->status === Message::STATUS_ACTIVE, 403, 'Only active messages can be edited.');

            $message->update($request->safe()->except('contact_ids'));
            if ($request->has('contact_ids')) {
                $message->contacts()->sync($request->validated('contact_ids'));
            }

            return $message;
        });

        return new MessageResource($message->load('contacts'));
    }

    /**
     * Cancel the specified message.
     */
    public function cancel(Request $request, Message $message): MessageResource
    {
        $message = $request->user()->messages()->findOrFail($message->getKey());
        $updated = $request->user()->messages()
            ->whereKey($message->getKey())
            ->where('status', Message::STATUS_ACTIVE)
            ->update([
                'status' => Message::STATUS_CANCELED,
                'canceled_at' => now(),
            ]);
        abort_unless($updated, 409, 'Only active messages can be canceled.');

        return new MessageResource($message->refresh()->load('contacts'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Message $message): JsonResponse
    {
        $message = $request->user()->messages()->findOrFail($message->getKey());
        $deleted = $request->user()->messages()
            ->whereKey($message->getKey())
            ->where('status', '!=', Message::STATUS_SENDING)
            ->delete();
        abort_unless($deleted, 409, 'Messages being sent cannot be deleted.');

        return response()->json([
            'message' => 'Message deleted successfully',
        ]);
    }
}
