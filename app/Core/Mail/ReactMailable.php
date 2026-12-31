<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\Interface\IRenderer;
use App\Support\Localization\PublicLocale;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Message;
use Illuminate\Support\HtmlString;

/**
 * A Mailable whose HTML and text parts come from a React Email template in
 * resources/js/mail, registered in renderer/registry/mail.ts.
 *
 * Subclasses keep envelope() (subject, from, reply-to) and implement template() and props().
 * The renderer's subject is used only when the envelope sets none. The message is rendered once,
 * at send time, in the Mailable's locale. When the renderer is down the
 * RendererUnavailableException propagates, so a queued Mailable is retried by the queue.
 */
abstract class ReactMailable extends Mailable
{
    private ?RenderedMail $rendered = null;

    /** A template name in renderer/registry/mail.ts. */
    abstract protected function template(): string;

    /**
     * Props for the template; they must pass its schema.
     *
     * @return array<string, mixed>
     */
    abstract protected function props(): array;

    final public function content(): Content
    {
        return new Content;
    }

    public function renderedMail(): RenderedMail
    {
        return $this->rendered ??= app(IRenderer::class)->mail($this->template(), $this->props(), $this->mailLocale());
    }

    /** A supported locale (PublicLocale); the renderer derives `dir` from it. */
    public function mailLocale(): string
    {
        return PublicLocale::normalize($this->locale ?? app()->getLocale());
    }

    /**
     * @return array{html: HtmlString, text: HtmlString}
     */
    protected function buildView(): array
    {
        $mail = $this->renderedMail();

        return ['html' => new HtmlString($mail->html), 'text' => new HtmlString($mail->text)];
    }

    /**
     * @param  Message  $message
     * @return $this
     */
    protected function buildSubject($message)
    {
        if (blank($this->subject)) {
            $this->subject = $this->renderedMail()->subject;
        }

        return parent::buildSubject($message);
    }
}
