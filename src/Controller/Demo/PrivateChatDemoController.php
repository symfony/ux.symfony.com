<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Controller\Demo;

use App\Entity\PrivateMessage;
use App\Enum\PenPal;
use App\Form\PrivateMessageForm;
use App\Service\DemoRepository;
use App\Service\PrivateChat;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Exception\ExceptionInterface as MercureException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\Turbo\TurboBundle;

/**
 * In your app, $me is the logged-in user.
 */
#[Route('/demos/turbo/private-chat')]
final class PrivateChatDemoController extends AbstractController
{
    public function __construct(
        private readonly PrivateChat $chat,
        private readonly DemoRepository $demoRepository,
        private readonly FormFactoryInterface $formFactory,
        private readonly HubInterface $hub,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'limiter.private_chat')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/{me}/{contact}', name: 'app_demo_turbo_private_chat', methods: ['GET'])]
    public function show(PenPal $me = PenPal::Otto, PenPal $contact = PenPal::Luna): Response
    {
        if ($me === $contact) {
            throw $this->createNotFoundException();
        }

        $this->chat->start();

        return $this->renderChat($me, $contact);
    }

    /**
     * Opens the chat of one browser in another one.
     */
    #[Route('/join/{chat}/{me}/{contact}', name: 'app_demo_turbo_private_chat_join', methods: ['GET'])]
    public function join(Uuid $chat, PenPal $me, PenPal $contact): Response
    {
        $this->chat->join($chat);

        return $this->redirectToConversation($me, $contact);
    }

    #[Route('/{me}/{contact}/send', name: 'app_demo_turbo_private_chat_send', methods: ['POST'])]
    public function send(PenPal $me, PenPal $contact, Request $request): Response
    {
        $form = $this->createSendForm($me, $contact);
        $message = null;

        if ($this->accepts($form, $request)) {
            $message = $this->chat->send($me, $contact, $form->get('text')->getData());
            $this->deliver($message, 'message');
        }

        if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            $request->setRequestFormat(TurboBundle::STREAM_FORMAT);

            return $this->render('demos/turbo/private_chat/sent.stream.html.twig', [
                'form' => $form,
                'me' => $me,
                'contact' => $contact,
                'message' => $message,
                'conversation' => $this->chat->conversation($me, $contact),
            ]);
        }

        return $message ? $this->redirectToConversation($me, $contact) : $this->renderChat($me, $contact, ['form' => $form]);
    }

    #[Route('/{me}/{contact}/edit/{id}', name: 'app_demo_turbo_private_chat_edit', methods: ['GET', 'POST'])]
    public function edit(PenPal $me, PenPal $contact, Uuid $id, Request $request): Response
    {
        // Finds nothing if somebody else wrote this message
        $message = $this->chat->find($id, $me, $contact) ?? throw $this->createNotFoundException();

        $form = $this->formFactory->createNamed('edit_'.$id->toBase58(), PrivateMessageForm::class, ['text' => $message->text], [
            'action' => $this->generateUrl('app_demo_turbo_private_chat_edit', ['me' => $me->value, 'contact' => $contact->value, 'id' => $id]),
        ]);

        if ($this->accepts($form, $request)) {
            $this->chat->edit($message, $form->get('text')->getData());
            $this->deliver($message, 'edited');

            return $this->redirectToConversation($me, $contact);
        }

        return $this->renderChat($me, $contact, ['editing' => $message, 'editForm' => $form]);
    }

    #[Route('/{me}/{contact}/read/{last}', name: 'app_demo_turbo_private_chat_read', methods: ['POST'])]
    public function read(PenPal $me, PenPal $contact, Uuid $last): Response
    {
        $this->chat->markAsRead($me, $contact, $last);
        // Your other tabs and devices remove the badge too
        $this->publish($this->chat->topic($me), 'summary', ['conversation' => $this->chat->conversation($me, $contact)]);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{me}/{contact}/typing', name: 'app_demo_turbo_private_chat_typing', methods: ['POST'])]
    public function typing(PenPal $me, PenPal $contact): Response
    {
        $this->publish($this->chat->topic($contact), 'typing', ['person' => $me]);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{me}/online', name: 'app_demo_turbo_private_chat_online', methods: ['POST'])]
    public function online(PenPal $me): Response
    {
        $this->chat->markAsOnline($me);
        $this->publish($this->chat->topics(), 'online', ['person' => $me]);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * Sends each of the two people their own version of a message.
     */
    private function deliver(PrivateMessage $message, string $template): void
    {
        $author = $message->author;
        $recipient = $message->recipient;

        try {
            foreach ([[$author, $recipient], [$recipient, $author]] as [$me, $contact]) {
                $this->publish($this->chat->topic($me), $template, [
                    'me' => $me,
                    'contact' => $contact,
                    'message' => $message,
                    'conversation' => $this->chat->conversation($me, $contact),
                ]);
            }
        } catch (MercureException $e) {
            $this->logger->error('The private message is saved, but Mercure cannot deliver it.', ['exception' => $e]);
        }
    }

    /**
     * @param string|list<string>  $topics
     * @param array<string, mixed> $parameters
     */
    private function publish(string|array $topics, string $template, array $parameters): void
    {
        $stream = $this->renderView("demos/turbo/private_chat/$template.stream.html.twig", $parameters);

        $this->hub->publish(new Update($topics, $stream, private: true));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function accepts(FormInterface $form, Request $request): bool
    {
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$this->limiter->create($request->getClientIp())->consume()->isAccepted()) {
            $form->get('text')->addError(new FormError('You write too fast. Try again in one minute.'));
        }

        return $form->isSubmitted() && $form->isValid();
    }

    /**
     * @return FormInterface<mixed>
     */
    private function createSendForm(PenPal $me, PenPal $contact): FormInterface
    {
        return $this->formFactory->createNamed('message', PrivateMessageForm::class, options: [
            'action' => $this->generateUrl('app_demo_turbo_private_chat_send', ['me' => $me->value, 'contact' => $contact->value]),
        ]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function renderChat(PenPal $me, PenPal $contact, array $parameters = []): Response
    {
        return $this->render('demos/turbo/private_chat.html.twig', $parameters + [
            'demo' => $this->demoRepository->find('turbo', 'private-chat'),
            'relatedLiveDemo' => null,
            'chat' => $this->chat,
            'me' => $me,
            'contact' => $contact,
            'form' => $this->createSendForm($me, $contact),
            'editing' => null,
        ]);
    }

    private function redirectToConversation(PenPal $me, PenPal $contact): Response
    {
        return $this->redirectToRoute('app_demo_turbo_private_chat', ['me' => $me->value, 'contact' => $contact->value], Response::HTTP_SEE_OTHER);
    }
}
