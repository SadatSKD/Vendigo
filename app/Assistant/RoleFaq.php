<?php

namespace App\Assistant;

class RoleFaq
{
    /** Answer common role questions from reviewed facts, even when Gemini is unavailable. */
    public function answer(string $question, string $visitorRole): ?array
    {
        // Questions asking how to use a page should continue through normal navigation help.
        $actionQuestion = preg_match('/\b(?:how|where|apply|request|submit|open|find|start)\b|কীভাবে|কিভাবে|কোথায়|আবেদন করব|জমা/iu', $question) === 1;
        $explicitRoleIntent = preg_match('/\b(?:work|job|role|roles|responsibilit(?:y|ies)|duties|responsible|difference)\b|কাজ|দায়িত্ব|দায়িত্ব|ভূমিকা/iu', $question) === 1;
        if ($actionQuestion && ! $explicitRoleIntent) return null;

        $roleNames = [
            'admin' => '/\b(?:admin|administrator)\b|অ্যাডমিন|এডমিন|প্রশাসক/iu',
            'operator' => '/\b(?:operator|organizer|organiser)\b|অপারেটর|অর্গানাইজার/iu',
            'replenisher' => '/\b(?:replenisher|restocker)\b|রিপ্লেনিশার|রিস্টকার/iu',
            'site_host' => '/\bsite[ -]?host\b|\bapplicant\b|সাইট হোস্ট|আবেদনকারী/iu',
            'user' => '/\b(?:normal|regular|ordinary)\s+users?\b|\busers?\b|\bcustomers?\b|সাধারণ ব্যবহারকারী|সাধারণ ইউজার|নরমাল ইউজার|কাস্টমার/iu',
        ];
        $isRoleQuestion = preg_match('/\b(?:what|who|work|job|role|roles|responsibilit(?:y|ies)|duties|responsible|does|do|explain|describe|about|tell|difference|different|versus|vs|kaj|ki|kore|bolo|bolen|bolun)\b|কাজ|দায়িত্ব|দায়িত্ব|ভূমিকা|কে|কী|কি|করে|সম্পর্কে|বল/iu', $question) === 1;
        if (! $isRoleQuestion) return null;

        $mentioned = array_keys(array_filter($roleNames, fn ($pattern) => preg_match($pattern, $question) === 1));
        if ($mentioned === [] && preg_match('/\b(?:all|each|every|different)\s+roles?\b|\bwhat\s+(?:are\s+the\s+)?roles\b|সবার কাজ|কার কী কাজ/iu', $question) === 1) {
            $mentioned = array_keys($roleNames);
        }
        if ($mentioned === []) return null;

        $language = AnswerLanguage::isBangla($question) ? 'bn' : 'en';
        $facts = config('assistant.role_faq', []);
        $parts = [];
        foreach ($mentioned as $role) {
            if (! isset($facts[$role][$language])) continue;
            $parts[] = $facts[$role][$language];
        }
        if ($parts === []) return null;

        $answer = implode(' ', $parts);
        if (count($mentioned) === 1 && $mentioned[0] === 'operator'
            && preg_match('/\b(?:organizer|organiser)\b|অর্গানাইজার/iu', $question) === 1) {
            $answer = ($language === 'bn' ? 'ভেন্ডিগোতে অর্গানাইজার বলতে অপারেটরকে বোঝানো হয়। ' : 'Vendigo calls this role Operator. ').$answer;
        }

        // A role explanation links to a page only when this visitor may open that page.
        $links = match (true) {
            count($mentioned) !== 1 => [],
            $mentioned[0] === $visitorRole && $visitorRole === 'replenisher' => ['my_stops'],
            $mentioned[0] === $visitorRole && in_array($visitorRole, ['admin', 'operator'], true) => ['dashboard'],
            in_array($mentioned[0], ['user', 'site_host'], true) && in_array($visitorRole, ['user', 'site_host'], true) => ['applications'],
            default => [],
        };

        return ['answer' => $answer, 'link_ids' => $links];
    }
}
