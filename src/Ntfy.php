<?php

declare(strict_types=1);

namespace Kjgcoop\DrawAndLog;

/** Sends notifications. See https://docs.ntfy.sh/publish/ */
final class Ntfy
{
    public function __construct(private readonly Config $config, private readonly Images $images)
    {
    }

    public function isConfigured(): bool
    {
        return $this->config->ntfyTopic !== '';
    }

    /**
     * @param array<string, mixed> $day
     * @return array<string, mixed>
     */
    public function promptMessage(array $day): array
    {
        $app = $this->config->appUrl;
        $message = [
            'title' => 'Draw this today',
            'message' => $day['prompt_text'] !== '' ? $day['prompt_text'] : "Today's prompt is a picture.",
            'click' => "$app/index.php",
            'actions' => [
                ['action' => 'view', 'label' => 'I drew this', 'url' => "$app/entry.php?day={$day['id']}"],
                ['action' => 'view', 'label' => 'Something else', 'url' => "$app/entry.php"],
                [
                    'action' => 'http',
                    'label' => 'Sleep',
                    'url' => "$app/sleep.php",
                    'method' => 'POST',
                    'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
                    'body' => 'token=' . $day['token'],
                    // Dismisses the notification, but only if the request worked.
                    'clear' => true,
                ],
            ],
        ];

        return $message + $this->attachment($day['prompt_image']);
    }

    /**
     * An extra prompt, sent while testing. It has no buttons and doesn't open
     * the app, because those would act on the day's official prompt instead.
     *
     * @param array<string, mixed> $prompt
     * @return array<string, mixed>
     */
    public function extraMessage(array $prompt): array
    {
        return [
            'title' => 'Test prompt (not logged)',
            'message' => $prompt['text'] !== '' ? $prompt['text'] : 'This prompt is a picture.',
        ] + $this->attachment($prompt['image']);
    }

    /** @return array<string, string> */
    public function attachment(?string $image): array
    {
        return $image === null ? [] : [
            'attach' => $this->config->appUrl . '/image.php?' . $this->images->signedQuery($image),
            'filename' => 'prompt.jpg',
        ];
    }

    /** @param array<string, mixed> $message */
    public function publish(array $message): void
    {
        if (!$this->isConfigured()) {
            throw new SetupException("NTFY_TOPIC isn't set in .env, so there's nowhere to send notifications.");
        }

        $headers = ['Content-Type: application/json'];
        if ($this->config->ntfyToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->config->ntfyToken;
        }

        $curl = curl_init($this->config->ntfyUrl . '/');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(
                ['topic' => $this->config->ntfyTopic] + $message,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ]);
        $response = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($response === false) {
            throw new \RuntimeException("Couldn't reach ntfy: " . curl_error($curl));
        }
        if ($status !== 200) {
            throw new \RuntimeException("ntfy answered with HTTP $status: $response");
        }
    }
}
