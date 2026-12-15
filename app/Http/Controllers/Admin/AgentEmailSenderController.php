<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentEmailSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin list of email addresses allowed to send requests to the agent inbox. */
class AgentEmailSenderController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        AgentEmailSender::create($data + ['created_by' => $request->user()->id]);

        return back()->with('success', "{$data['email']} can now email the agent.");
    }

    public function update(Request $request, AgentEmailSender $sender): RedirectResponse
    {
        $sender->update($this->validated($request, $sender));

        return back()->with('success', "Updated {$sender->email}.");
    }

    public function destroy(AgentEmailSender $sender): RedirectResponse
    {
        $sender->delete();

        return back()->with('success', "{$sender->email} can no longer email the agent.");
    }

    private function validated(Request $request, ?AgentEmailSender $sender = null): array
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validateWithBag('sender', [
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('agent_email_senders', 'email')->ignore($sender?->id),
            ],
            'name' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'email.unique' => 'That address is already on the list.',
        ]);

        return [
            'email' => $data['email'],
            'name' => $data['name'] ?? null,
            'is_active' => $request->boolean('is_active', $sender === null),
        ];
    }
}
