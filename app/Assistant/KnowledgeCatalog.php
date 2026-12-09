<?php

namespace App\Assistant;

use Illuminate\Support\Facades\Route;

class KnowledgeCatalog
{
    public function allowed(string $role): array
    {
        return collect(config('assistant.links', []))
            ->filter(fn (array $link) => in_array($role, $link['roles'], true) && Route::has($link['route']))
            ->map(fn (array $link, string $id) => [
                'id' => $id,
                'label' => $link['label'],
                'description' => $link['description'],
            ])->values()->all();
    }

    public function resolve(string $role, array $ids): array
    {
        $allowed = collect($this->allowed($role))->keyBy('id');

        return collect($ids)->filter(fn ($id) => is_string($id))->unique()
            ->filter(fn (string $id) => $allowed->has($id))
            ->take(3)
            ->map(function (string $id) {
                $link = config("assistant.links.$id");

                return ['label' => $link['label'], 'url' => route($link['route'])];
            })->values()->all();
    }

    public function pageDescription(?string $routeName, string $role): string
    {
        foreach (config('assistant.links', []) as $link) {
            if ($link['route'] === $routeName && in_array($role, $link['roles'], true)) {
                return $link['label'].': '.$link['description'];
            }
        }

        return 'A Vendigo page; its private contents are not shared with the assistant.';
    }

    /** Known answers stay accurate even when Gemini is unavailable. */
    public function fallback(string $question, string $role): array
    {
        $bangla = AnswerLanguage::isBangla($question);
        $cost = preg_match('/cost|price|fee|charge|khoroch|koto|\bdam\b|daam|\x{09A6}\x{09BE}\x{09AE}|\x{0996}\x{09B0}\x{099A}/iu', $question) === 1;
        $links = in_array($role, ['site_host', 'user'], true) ? ['request_machine', 'applications'] : ($role === 'guest' ? ['register'] : []);

        if ($cost) {
            $answer = $bangla
                ? 'ভেন্ডিগো এখনো নির্দিষ্ট ইনস্টলেশন বা হোস্টিং খরচ প্রকাশ করেনি। আপনার জায়গার তথ্য দিয়ে আবেদন করুন; পর্যালোচনার সময় শর্ত ও খরচ নিশ্চিত করা হবে।'
                : 'Vendigo has not published a fixed installation or hosting price. Apply with your site details; the team will confirm any terms and cost during review.';

            return ['answer' => $answer, 'link_ids' => $links];
        }

        if (preg_match('/vending|machine|মেশিন|ভেন্ডিং|boshate|lagbe/iu', $question) === 1) {
            $answer = $bangla
                ? 'আপনার জায়গায় ভেন্ডিগো মেশিন বসাতে অ্যাকাউন্টে লগইন করে সাইটের তথ্য দিন এবং আবেদন জমা দিন। জায়গাটি উপযুক্ত হলে ভেন্ডিগো মেশিন স্থাপন ও পরিচালনা করবে।'
                : 'Sign in or create an account, describe your site, and submit a request. If Vendigo approves the location, Vendigo installs and operates the machine.';

            return ['answer' => $answer, 'link_ids' => $links];
        }

        return [
            'answer' => $bangla ? 'মোনু এখন উত্তর দিতে পারছে না। একটু পরে আবার চেষ্টা করুন।' : 'Monu cannot answer right now. Please try again shortly.',
            'link_ids' => $role === 'guest' ? ['register', 'login'] : (in_array($role, ['site_host', 'user'], true) ? ['applications'] : ['dashboard']),
        ];
    }
}
