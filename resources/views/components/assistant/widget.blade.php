@php
    $monuUser = Auth::user();
    $monuRole = $monuUser?->role ?? 'guest';
@endphp
<div id="vendigo-monu"
     data-monu-endpoint="{{ route('assistant.message') }}"
     data-monu-page="{{ request()->route()?->getName() ?? 'home' }}"
     data-monu-identity="{{ $monuUser?->id ?? 'guest' }}"
     data-monu-role="{{ $monuRole }}"
     data-monu-csrf="{{ csrf_token() }}">
    <section id="vendigo-monu-panel" class="monu-panel" role="dialog" aria-label="Chat with Vendigo Monu" aria-modal="false" hidden>
        <header class="monu-header">
            <img src="{{ asset('images/vendigo-monu.png') }}" alt="" width="42" height="42">
            <div class="monu-header-copy"><strong>Vendigo Monu</strong><small>Here to help you find your way</small></div>
            <div class="monu-header-actions">
                <button type="button" class="monu-refresh" data-monu-refresh aria-label="Start new chat" title="Start new chat">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 1-2.3-5.7"/><path d="M20 4v6h-6"/></svg>
                </button>
                <button type="button" class="monu-close" data-monu-close aria-label="Close chat">×</button>
            </div>
        </header>
        <div class="monu-messages" data-monu-messages aria-live="polite" aria-relevant="additions"></div>
        <div class="monu-suggestions" data-monu-suggestions>
            <button type="button" data-monu-suggest="How do I request a vending machine?">Request a machine</button>
            <button type="button" data-monu-suggest="What will it cost?">What will it cost?</button>
            <button type="button" data-monu-suggest="Explain this page to me.">Explain this page</button>
        </div>
        <form class="monu-form" data-monu-form>
            <label class="monu-label" for="monu-question">Ask in English, বাংলা, or Banglish</label>
            <div class="monu-input-row">
                <textarea id="monu-question" data-monu-input rows="1" maxlength="1000" placeholder="Ask Monu anything…" required></textarea>
                <button type="submit" data-monu-send aria-label="Send message">➤</button>
            </div>
        </form>
        <p class="monu-privacy">AI replies may be sent to Google. Please avoid passwords and private information.</p>
    </section>
    <span class="monu-greeting" aria-hidden="true">Hi! I am Vendigo monu</span>
    <button type="button" class="monu-launcher" data-monu-launcher aria-label="Open Vendigo Monu chat" aria-controls="vendigo-monu-panel" aria-expanded="false">
        <span class="monu-glow" aria-hidden="true"></span>
        <img src="{{ asset('images/vendigo-monu.png') }}" alt="" width="72" height="72">
    </button>
</div>
@vite('resources/js/assistant.js')
