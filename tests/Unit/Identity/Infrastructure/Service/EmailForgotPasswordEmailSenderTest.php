<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure\Service;

use App\Identity\Infrastructure\Service\EmailForgotPasswordEmailSender;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class EmailForgotPasswordEmailSenderTest extends TestCase
{
    public function testUsesConfiguredBaseUrlInResetLink(): void
    {
        $sentEmail = null;

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())
            ->method('send')
            ->willReturnCallback(static function (Email $email) use (&$sentEmail): void {
                $sentEmail = $email;
            });

        $sender = new EmailForgotPasswordEmailSender($mailer, 'no-reply@example.com');

        $_ENV['APP_BASE_URL'] = 'http://127.0.0.1:8000';

        try {
            $sender->sendPasswordResetEmail('user@example.com', 'admin', 'token-123');
        } finally {
            unset($_ENV['APP_BASE_URL']);
        }

        self::assertInstanceOf(Email::class, $sentEmail);
        self::assertSame('user@example.com', $sentEmail->getTo()[0]->getAddress());
        self::assertStringContainsString(
            'http://127.0.0.1:8000/forgot-password/reset-password?token=token-123',
            (string) $sentEmail->getHtmlBody(),
        );
    }
}
