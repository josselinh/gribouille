<?php

namespace App\Http\Controllers\Api;

use App\Enums\ShareType;
use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptAccessRequestRequest;
use App\Models\GroupCollectionAccessRequest;
use App\Models\WordGroupAccessRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Decisions of the creator of a group or collection on the access requests it received (an acceptance grants a
 * view sharing on a private item and a partial sharing on a public one, unless `share_type` says otherwise). The requests reach the creator through the notifications.
 */
class AccessRequestController extends Controller
{
    public function acceptWordGroup(AcceptAccessRequestRequest $request, WordGroupAccessRequest $wordGroupAccessRequest): Response
    {
        return $this->decide($wordGroupAccessRequest, accept: true, shareType: $request->shareType());
    }

    public function refuseWordGroup(WordGroupAccessRequest $wordGroupAccessRequest): Response
    {
        return $this->decide($wordGroupAccessRequest, accept: false);
    }

    public function acceptGroupCollection(AcceptAccessRequestRequest $request, GroupCollectionAccessRequest $groupCollectionAccessRequest): Response
    {
        return $this->decide($groupCollectionAccessRequest, accept: true, shareType: $request->shareType());
    }

    public function refuseGroupCollection(GroupCollectionAccessRequest $groupCollectionAccessRequest): Response
    {
        return $this->decide($groupCollectionAccessRequest, accept: false);
    }

    /**
     * @throws ValidationException
     */
    private function decide(WordGroupAccessRequest|GroupCollectionAccessRequest $accessRequest, bool $accept, ?ShareType $shareType = null): Response
    {
        Gate::authorize('manageAccess', $accessRequest->item);

        if (! $accessRequest->isPending()) {
            throw ValidationException::withMessages(['status' => __('access_requests.already_decided')]);
        }
        if ($accept && ! $accessRequest->item->isShareable()) {
            $kind = $accessRequest instanceof WordGroupAccessRequest ? 'word_group' : 'group_collection';
            throw ValidationException::withMessages(['status' => __("access_requests.not_shareable.{$kind}")]);
        }

        $accept
            ? $accessRequest->item->acceptAccessRequest($accessRequest, $shareType)
            : $accessRequest->item->refuseAccessRequest($accessRequest);

        return response()->noContent();
    }
}
