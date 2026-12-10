<?php

namespace App\Http\Controllers;

use App\Models\MachinePlacementApplication;
use App\Notifications\PlacementUpdateNotification;
use App\Services\PlacementTransitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlacementReviewController extends Controller
{
    public function index(Request $request): View
    {
        $isOperator = $request->user()->role === 'operator';
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 120) : '';
        // The operator lands on actionable assessments; "all" exposes outcomes when needed.
        $allowedStatuses = [...array_diff(MachinePlacementApplication::STATUSES, ['draft']), 'all', 'needs_assessment'];
        $status = in_array($request->query('status'), $allowedStatuses, true)
            ? $request->query('status') : ($isOperator ? 'needs_assessment' : 'all');
        $city = is_string($request->query('city')) ? mb_substr(trim($request->query('city')), 0, 120) : '';
        $dates = $request->validate(['submitted_from' => ['nullable', 'date_format:Y-m-d'], 'submitted_to' => ['nullable', 'date_format:Y-m-d']]);
        $submittedFrom = $dates['submitted_from'] ?? '';
        $submittedTo = $dates['submitted_to'] ?? '';
        $applications = MachinePlacementApplication::with('applicant')->where('status', '!=', 'draft')
            ->when($status === 'needs_assessment', fn ($query) => $query->whereIn('status', MachinePlacementApplication::ASSESSMENT_STATUSES))
            ->when(in_array($status, MachinePlacementApplication::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($city, fn ($query) => $query->where('city', 'like', '%'.$city.'%'))
            ->when($submittedFrom, fn ($query) => $query->whereDate('submitted_at', '>=', $submittedFrom))
            ->when($submittedTo, fn ($query) => $query->whereDate('submitted_at', '<=', $submittedTo))
            ->when($search, fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('reference', 'like', '%'.$search.'%')->orWhere('venue_name', 'like', '%'.$search.'%')
                    ->orWhere('address', 'like', '%'.$search.'%')->orWhereHas('applicant', fn ($users) => $users->where('name', 'like', '%'.$search.'%'));
            }))->orderByRaw("CASE WHEN status IN ('submitted','under_review','site_visit_scheduled','approved','installation_scheduled') THEN 0 ELSE 1 END")
            ->orderBy('submitted_at')->paginate(15)->withQueryString();
        $statusCounts = MachinePlacementApplication::where('status', '!=', 'draft')
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $openCount = collect(MachinePlacementApplication::OPEN_STATUSES)->sum(fn ($stage) => $statusCounts[$stage] ?? 0);
        $assessmentCount = collect(MachinePlacementApplication::ASSESSMENT_STATUSES)->sum(fn ($stage) => $statusCounts[$stage] ?? 0);
        $notifications = $request->user()->notifications()->latest()->take(5)->get();

        return view('placement.index', compact('applications', 'search', 'status', 'city', 'openCount', 'assessmentCount', 'statusCounts', 'isOperator', 'submittedFrom', 'submittedTo', 'notifications'));
    }

    public function show(Request $request, MachinePlacementApplication $application): View
    {
        abort_unless($request->user()->can('review', $application), 403);
        abort_if($application->status === 'draft', 404);
        $application->load(['applicant', 'events.actor', 'machine']);
        $request->user()->unreadNotifications()->where('data->application_id', $application->id)->update(['read_at' => now()]);

        return view('placement.show', compact('application'));
    }

    public function review(Request $request, MachinePlacementApplication $application, PlacementTransitionService $transitions): RedirectResponse
    {
        abort_unless($request->user()->can('review', $application), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['start', 'schedule_visit', 'complete_visit'])],
            'site_visit_at' => ['required_if:action,schedule_visit', 'nullable', 'date', 'after:now'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);
        [$to, $message, $attributes] = match ($data['action']) {
            'start' => ['under_review', 'Vendigo started reviewing the site.', []],
            'schedule_visit' => ['site_visit_scheduled', 'A site visit has been scheduled.', ['site_visit_at' => $this->dhakaTime($data['site_visit_at'])]],
            'complete_visit' => ['under_review', 'The site visit is complete; review continues.', []],
        };
        $transitions->change($application, $to, $request->user(), $message, $data['internal_note'] ?? null, $attributes);
        if ($data['action'] === 'schedule_visit') $application->applicant?->notify(new PlacementUpdateNotification($application, $message));

        return back()->with('success', 'Review updated.');
    }

    public function decision(Request $request, MachinePlacementApplication $application, PlacementTransitionService $transitions): RedirectResponse
    {
        abort_unless($request->user()->can('decide', $application), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:2000'],
        ]);
        $message = $data['decision'] === 'approved' ? 'The site has been approved for installation planning.' : $data['reason'];
        $transitions->change($application, $data['decision'], $request->user(), $message, attributes: [
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'decision_reason' => $data['reason'] ?? null,
        ]);
        $application->applicant?->notify(new PlacementUpdateNotification($application, $message));

        return back()->with('success', 'Decision saved.');
    }

    public function schedule(Request $request, MachinePlacementApplication $application, PlacementTransitionService $transitions): RedirectResponse
    {
        abort_unless($request->user()->can('decide', $application), 403);
        $data = $request->validate(['installation_at' => ['required', 'date', 'after:now']]);
        $transitions->change($application, 'installation_scheduled', $request->user(), 'Installation has been scheduled.', attributes: ['installation_at' => $this->dhakaTime($data['installation_at'])]);
        $application->applicant?->notify(new PlacementUpdateNotification($application, 'Installation has been scheduled.'));

        return back()->with('success', 'Installation scheduled.');
    }

    private function dhakaTime(string $value): Carbon
    {
        // HTML datetime-local has no timezone. The deployment sites are in Bangladesh.
        $date = Carbon::parse($value, 'Asia/Dhaka')->utc();
        if (! $date->isFuture()) throw ValidationException::withMessages(['date' => 'Choose a future date and time in Bangladesh time.']);
        return $date;
    }
}
