<?php

namespace App\Http\Controllers;

use App\Policies\MarsAccess;
use App\Services\LeadWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActionController extends Controller
{
    public function index(Request $request, MarsAccess $access): View
    {
        $tasks = $access->tasks($request->user())->with('lead:id,full_name,do_not_contact_at')
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderBy('due_at')->orderBy('id')->paginate(20);

        return view('actions.index', compact('tasks'));
    }

    public function complete(Request $request, string $task, LeadWorkflow $workflow): RedirectResponse
    {
        $workflow->complete($request->user(), $task);

        return to_route('actions.index')->with('status', 'Tugas berhasil diselesaikan.');
    }
}
