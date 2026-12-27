<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notify;

/** The letter to the club team (MAIL_TEAM_ADDRESS, one or more addresses split by commas) about every new member, sent from the "mail" queue. */
class NewMember extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $user, public string $via)
    {
        $this->onQueue('mail');
    }

    /** Tells the team about a member who has just signed up; $via is "email", "phone" or the social network's name. */
    public static function send(User $user, string $via): void
    {
        $addresses = array_values(array_filter(array_map('trim', explode(',', (string) config('mail.team_address')))));
        if ($addresses) {
            Notify::route('mail', $addresses)->notify((new self($user, $via))->locale(config('app.locale')));
        }
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('New member: :name', ['name' => $this->user->name]))
            ->line(__('A new member has signed up on :site.', ['site' => config('app.name')]))
            ->line(__('Name: :name', ['name' => $this->user->name]))
            ->line($this->user->email ? __('Email: :email', ['email' => $this->user->email]) : __('Phone: :phone', ['phone' => (string) $this->user->phone]))
            ->line(__('Signed up with: :via', ['via' => match ($this->via) {
                'email' => __('email and password'),
                'phone' => __('phone number and SMS code'),
                default => $this->via,
            }]))
            ->line(__('Language: :locale', ['locale' => $this->user->locale]))
            ->action(__('Open the profile'), route('people.show', $this->user));
    }
}
