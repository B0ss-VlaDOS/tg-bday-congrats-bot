<?php

declare(strict_types=1);

namespace App;

final class UpdateProcessor
{
    public function __construct(
        private readonly ChatRepository $chatRepository,
        private readonly MemberRepository $memberRepository,
        private readonly UserStateRepository $userStateRepository,
        private readonly ?int $selectedChatId,
        private readonly TelegramService $telegramService,
        private readonly Logger $logger,
    ) {
    }

    public function process(array $update): void
    {
        $this->logger->info('telegram.update.received', 'Incoming update received.', [
            'update_id' => $update['update_id'] ?? null,
            'keys' => array_keys($update),
        ]);

        if (isset($update['message'])) {
            $this->processMessage($update['message']);
        }

        if (isset($update['chat_member'])) {
            $this->processChatMember($update['chat_member']);
        }
    }

    private function processMessage(array $message): void
    {
        if (!isset($message['chat']['id'])) {
            return;
        }

        $chat = $message['chat'];
        $this->chatRepository->upsert($chat);

        if (($chat['type'] ?? '') === 'private') {
            $this->processPrivateMessage($message);
            return;
        }

        if (isset($message['from']['id'])) {
            $this->memberRepository->upsertFromTelegramUser(
                $chat['id'],
                $message['from'],
                'member',
                true
            );
        }

        foreach ($message['new_chat_members'] ?? [] as $user) {
            $this->memberRepository->upsertFromTelegramUser($chat['id'], $user, 'member', true);
            $this->userStateRepository->upsert((int) $user['id'], 'awaiting_birthdate', (int) $chat['id']);
            $this->logger->info('telegram.member.joined', 'New chat member added from message update.', [
                'chat_id' => $chat['id'],
                'telegram_user_id' => $user['id'] ?? null,
            ]);

            try {
                $me = $this->telegramService->getMe();
                $username = (string) ($me['username'] ?? '');

                if ($username !== '') {
                    $this->telegramService->sendBirthdayRequestPrompt(
                        $chat['id'],
                        $username,
                        $chat['id']
                    );
                }
            } catch (\Throwable $exception) {
                $this->logger->error('telegram.member.join_prompt_failed', 'Failed to send birthday request prompt.', [
                    'chat_id' => $chat['id'],
                    'telegram_user_id' => $user['id'] ?? null,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if (isset($message['left_chat_member']['id'])) {
            $this->memberRepository->deleteByChatAndUser(
                $chat['id'],
                $message['left_chat_member']['id']
            );
            $this->logger->info('telegram.member.left', 'Chat member left from message update.', [
                'chat_id' => $chat['id'],
                'telegram_user_id' => $message['left_chat_member']['id'],
            ]);
        }
    }

    private function processChatMember(array $chatMember): void
    {
        if (!isset($chatMember['chat']['id'], $chatMember['new_chat_member']['user']['id'])) {
            return;
        }

        $chat = $chatMember['chat'];
        $this->chatRepository->upsert($chat);

        $newState = $chatMember['new_chat_member'];
        $status = (string) ($newState['status'] ?? 'member');
        $isInChat = !in_array($status, ['left', 'kicked'], true);
        if ($isInChat) {
            $this->memberRepository->upsertFromTelegramUser(
                $chat['id'],
                $newState['user'],
                $status,
                true
            );
        } else {
            $this->memberRepository->deleteByChatAndUser(
                $chat['id'],
                $newState['user']['id']
            );
        }

        $this->logger->info('telegram.chat_member.updated', 'chat_member update processed.', [
            'chat_id' => $chat['id'],
            'telegram_user_id' => $newState['user']['id'],
            'status' => $status,
            'is_in_chat' => $isInChat,
        ]);
    }

    private function processPrivateMessage(array $message): void
    {
        if (!isset($message['from']['id'], $message['chat']['id'])) {
            return;
        }

        $userId = (int) $message['from']['id'];
        $text = trim((string) ($message['text'] ?? ''));
        $state = $this->userStateRepository->get($userId);

        if (preg_match('/^\/start(?:\s+bd_(-?\d+))?$/u', $text, $matches) === 1) {
            $pendingChatId = isset($matches[1]) ? (int) $matches[1] : $this->selectedChatId;
            $this->userStateRepository->upsert($userId, 'awaiting_birthdate', $pendingChatId);
            $this->telegramService->sendMessage(
                $message['chat']['id'],
                "Отправьте, пожалуйста, вашу дату рождения в формате ДД.ММ. Например: 07.11"
            );
            return;
        }

        if ($state !== null && ($state['state'] ?? '') === 'awaiting_birthdate') {
            if (preg_match('/^(0?[1-9]|[12][0-9]|3[01])[.\-\/](0?[1-9]|1[0-2])$/', $text, $matches) !== 1) {
                $this->telegramService->sendMessage(
                    $message['chat']['id'],
                    "Не понял дату. Отправьте её в формате ДД.ММ, например: 07.11"
                );
                return;
            }

            $day = (int) $matches[1];
            $month = (int) $matches[2];
            $targetChatId = isset($state['pending_chat_id']) && $state['pending_chat_id'] !== null
                ? (int) $state['pending_chat_id']
                : $this->selectedChatId;

            if ($targetChatId !== null) {
                $this->memberRepository->upsertPrivateUserToChat($targetChatId, $message['from']);
                $updated = $this->memberRepository->setBirthdayForChatUser($targetChatId, $userId, $day, $month);
            } else {
                $updated = $this->memberRepository->setBirthdayForUserAcrossChats($userId, $day, $month);
            }
            $this->userStateRepository->delete($userId);

            $this->logger->info('telegram.birthdate.saved', 'Birthday saved from private chat.', [
                'telegram_user_id' => $userId,
                'birth_day' => $day,
                'birth_month' => $month,
                'updated_rows' => $updated,
                'target_chat_id' => $targetChatId ?? null,
            ]);

            $this->telegramService->sendMessage(
                $message['chat']['id'],
                sprintf('Спасибо. Сохранил дату рождения: %02d.%02d', $day, $month)
            );
            return;
        }

        $activeChats = $this->memberRepository->getActiveChatsForUser($userId);
        $fallbackChatId = $activeChats !== [] && isset($activeChats[0]['chat_id'])
            ? (int) $activeChats[0]['chat_id']
            : $this->selectedChatId;

        if ($fallbackChatId !== null) {
            $this->userStateRepository->upsert($userId, 'awaiting_birthdate', $fallbackChatId);
            $this->telegramService->sendMessage(
                $message['chat']['id'],
                "Чтобы я поздравлял вас автоматически, отправьте дату рождения в формате ДД.ММ. Например: 07.11"
            );
        }
    }
}
