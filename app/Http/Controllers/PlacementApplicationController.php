<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlacementApplicationRequest;
use App\Models\MachinePlacementApplication;
use App\Models\User;
use App\Notifications\PlacementUpdateNotification;
use App\Services\CloudinaryImageService;
use App\Services\PlacementTransitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class PlacementApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $applications = $request->user()->placementApplications()->latest()->paginate(10);
        $notifications = $request->user()->notifications()->latest()->take(5)->get();

        return view('applications.index', compact('applications', 'notifications'));
    }

    public function create(): View
    {
        return view('applications.form', ['application' => null]);
    }

    public function store(PlacementApplicationRequest $request, CloudinaryImageService $images, PlacementTransitionService $transitions): RedirectResponse
    {
        $submitNow = $request->input('intent') === 'submit';
        $data = collect($request->validated())->except(['image', 'remove_image', 'intent'])->all();
        if ($submitNow) Validator::make($data, PlacementApplicationRequest::submissionRules())->validate();
        $image = null;
        try {
            if ($request->hasFile('image')) $image = $images->upload($request->file('image'), 'placement-applications');
            $application = DB::transaction(function () use ($data, $image, $request, $submitNow, $transitions) {
                $application = MachinePlacementApplication::create($data + [
                    'reference' => 'PL-'.Str::upper((string) Str::ulid()),
                    'applicant_id' => $request->user()->id,
                    'status' => 'draft',
                    'image_url' => $image['url'] ?? null,
                    'image_public_id' => $image['public_id'] ?? null,
                ]);
                $application->events()->create([
                    'actor_id' => $request->user()->id,
                    'to_status' => 'draft',
                    'public_message' => 'Application draft created.',
                ]);
                if ($submitNow) {
                    $transitions->change($application, 'submitted', $request->user(),
                        'Application submitted to Vendigo.', attributes: ['submitted_at' => now()]);
                }
                return $application;
            });
        } catch (Throwable $exception) {
            $images->deleteQuietly($image['public_id'] ?? null);
            report($exception);
            return back()->withInput()->withErrors(['application' => 'The application could not be saved. Please try again.']);
        }

        if ($submitNow) $this->notifyAdmins($application);
        return redirect()->route('applications.show', $application)->with('success', $submitNow
            ? 'Application submitted. It is now in Vendigo’s review queue.'
            : 'Draft saved. It has not been sent to Vendigo. Choose Submit application when ready.');
    }

    public function show(Request $request, MachinePlacementApplication $application): View
    {
        abort_unless($request->user()->can('view', $application), 403);
        $application->load(['events.actor', 'machine']);
        $request->user()->unreadNotifications()->where('data->application_id', $application->id)->update(['read_at' => now()]);

        return view('applications.show', compact('application'));
    }

    public function edit(Request $request, MachinePlacementApplication $application): View
    {
        abort_unless($request->user()->can('update', $application), 403);
        return view('applications.form', compact('application'));
    }

    public function update(PlacementApplicationRequest $request, MachinePlacementApplication $application, CloudinaryImageService $images, PlacementTransitionService $transitions): RedirectResponse
    {
        abort_unless($request->user()->can('update', $application), 403);
        $submitNow = $request->input('intent') === 'submit';
        $data = collect($request->validated())->except(['image', 'remove_image', 'intent'])->all();
        if ($submitNow) Validator::make(array_merge($application->toArray(), $data), PlacementApplicationRequest::submissionRules())->validate();
        $oldPublicId = $application->image_public_id;
        $image = null;
        try {
            if ($request->hasFile('image')) $image = $images->upload($request->file('image'), 'placement-applications');
        } catch (Throwable $exception) {
            report($exception);
            return back()->withInput()->withErrors(['image' => 'The photo could not be uploaded. Check Cloudinary configuration and try again.']);
        }
        if ($image) $data += ['image_url' => $image['url'], 'image_public_id' => $image['public_id']];
        elseif ($request->boolean('remove_image')) $data += ['image_url' => null, 'image_public_id' => null];
        try {
            DB::transaction(function () use ($application, $data, $submitNow, $request, $transitions) {
                $locked = MachinePlacementApplication::lockForUpdate()->findOrFail($application->id);
                abort_unless($locked->status === 'draft', 409, 'This draft has already been submitted.');
                $locked->update($data);
                if ($submitNow) {
                    $transitions->change($locked, 'submitted', $request->user(),
                        'Application submitted to Vendigo.', attributes: ['submitted_at' => now()]);
                }
            });
        } catch (Throwable $exception) {
            $images->deleteQuietly($image['public_id'] ?? null);
            throw $exception;
        }
        if ($image || $request->boolean('remove_image')) $images->deleteQuietly($oldPublicId);

        if ($submitNow) $this->notifyAdmins($application->fresh());
        return redirect()->route('applications.show', $application)->with('success', $submitNow
            ? 'Application submitted. It is now in Vendigo’s review queue.'
            : 'Draft updated. It has not been sent to Vendigo.');
    }

    public function submit(Request $request, MachinePlacementApplication $application, PlacementTransitionService $transitions): RedirectResponse
    {
        abort_unless($request->user()->can('submit', $application), 403);
        Validator::make($application->toArray(), PlacementApplicationRequest::submissionRules())->validate();
        $transitions->change($application, 'submitted', $request->user(), 'Application submitted to Vendigo.', attributes: ['submitted_at' => now()]);
        $this->notifyAdmins($application);

        return redirect()->route('applications.show', $application)->with('success', 'Application submitted. We will review the site.');
    }

    /** The committed request remains visible in the admin queue even if notification delivery fails. */
    private function notifyAdmins(MachinePlacementApplication $application): void
    {
        try {
            Notification::send(User::where('role', 'admin')->get(),
                new PlacementUpdateNotification($application, 'A new machine placement request needs review.'));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function withdraw(Request $request, MachinePlacementApplication $application, PlacementTransitionService $transitions): RedirectResponse
    {
        abort_unless($request->user()->can('withdraw', $application), 403);
        $transitions->change($application, 'withdrawn', $request->user(), 'Application withdrawn by the site host.');

        return redirect()->route('applications.show', $application)->with('success', 'Application withdrawn.');
    }
}
