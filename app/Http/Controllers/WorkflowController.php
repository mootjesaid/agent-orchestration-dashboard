<?php

namespace App\Http\Controllers;

use App\Actions\Workflows\ManageWorkflowState;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class WorkflowController extends Controller
{
    public function index(Request $request): Response
    {
        $workflows = DB::table('workflows')
            ->join('workflow_request_revisions as revisions', function ($join): void {
                $join->on('revisions.workflow_id', '=', 'workflows.id')
                    ->on('revisions.revision', '=', 'workflows.request_revision');
            })
            ->where('workflows.owner_id', $this->ownerId($request))
            ->select(['workflows.id', 'workflows.status', 'workflows.request_revision', 'workflows.updated_at'])
            ->selectRaw('substr(revisions.request, 1, 180) as preview')
            ->orderByDesc('workflows.updated_at')
            ->orderByDesc('workflows.id')
            ->simplePaginate(15);

        return $this->renderPrivate($request, 'dashboard', [
            'workflows' => $workflows,
        ]);
    }

    public function store(Request $request, ManageWorkflowState $workflows): RedirectResponse
    {
        $text = $request->validate([
            'request' => ['required', 'string', 'max:12000'],
        ])['request'];
        if (Str::trim($text) === '') {
            throw ValidationException::withMessages(['request' => __('validation.required', ['attribute' => 'request'])]);
        }

        $owner = $this->ownerId($request);
        $workflow = (string) Str::uuid();

        $workflows->create($workflow, $text, 'user:'.$owner, 'Submitted from the dashboard', $owner);

        return to_route('workflows.show', ['workflow' => $workflow]);
    }

    public function show(Request $request, string $workflow): Response
    {
        $owner = $this->ownerId($request);

        $history = DB::transaction(function () use ($workflow, $owner): array {
            $record = DB::table('workflows')->where('id', $workflow)->where('owner_id', $owner)
                ->first(['id', 'status', 'version', 'request_revision', 'created_at']);
            abort_if($record === null, 404);

            return [
                'workflow' => $record,
                'revisions' => DB::table('workflow_request_revisions')->where('workflow_id', $workflow)
                    ->orderByDesc('revision')->get(['revision', 'request']),
                'events' => DB::table('workflow_events')->where('workflow_id', $workflow)->orderByDesc('sequence')
                    ->get(['sequence', 'request_revision', 'command', 'previous_status', 'status', 'actor', 'cause', 'created_at']),
            ];
        });

        return $this->renderPrivate($request, 'workflows/show', $history);
    }

    /** @param array<string, mixed> $props */
    private function renderPrivate(Request $request, string $component, array $props): Response
    {
        Inertia::encryptHistory();
        $response = Inertia::render($component, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function ownerId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user->id;
    }
}
