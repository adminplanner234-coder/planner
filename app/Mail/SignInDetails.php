<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The sign-in details an admin sends to a person: the username, assigned area and password of each of
 * their accounts. Worded like credentialsMessage() in public/assets/js/core/utils.js, which shows the
 * same message on the Users screen.
 */
class SignInDetails extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, User>  $accounts  all of them the same person's
     * @param  array<string, string>  $passwords  by account id; left out for a password that hasn't changed
     */
    public function __construct(public Collection $accounts, public array $passwords = []) {}

    public function envelope(): Envelope
    {
        $area = $this->accounts->first()->area;

        return new Envelope(subject: $this->accounts->count() > 1
            ? 'Your Action Plan Tracker accounts'
            : 'Your Action Plan Tracker account'.($area ? " for {$area}" : ''));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.sign-in-details', with: [
            'firstName' => Str::before($this->accounts->first()->name, ' '),
            'outro' => $this->outro(),
        ]);
    }

    private function outro(): string
    {
        if ($this->accounts->count() > 1) {
            return "Each assigned area has its own username and password. Sign in with the one for the area you're reporting on.";
        }
        $area = $this->accounts->first()->area;

        return $area ? "Use these only for {$area}. If you handle other areas, each one has its own username and password." : '';
    }
}
