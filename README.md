<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Envio de mensagens agendadas

Mensagens ativas são preparadas após `expires_at`. Para cada contato são criadas entregas de SMS e WhatsApp para todos os telefones e de e-mail para todos os endereços. Obtenha e registre os consentimentos exigidos pelos provedores antes de habilitar o envio: a aplicação não coleta nem valida esses consentimentos.

Configure as variáveis em `.env.example`: conta e token Twilio, remetentes SMS e WhatsApp em E.164 (sem o prefixo `whatsapp:`), SID do template aprovado, chave SendGrid, remetente verificado e chave pública do Signed Event Webhook. O template de WhatsApp deve aceitar o conteúdo da mensagem na variável `{{1}}` e respeitar as regras da Meta/Twilio para conteúdo, tamanho e janela de atendimento. Confirme que esse template foi aprovado para o uso pretendido antes de ativar o serviço.

Configure `APP_URL` com a URL pública HTTPS exata e, quando houver proxy, configure os proxies confiáveis do Laravel para que o esquema e host originais sejam preservados na validação da assinatura Twilio. A aplicação informa automaticamente à Twilio o callback `/api/webhooks/twilio/{delivery}`. No SendGrid, habilite o Signed Event Webhook em `/api/webhooks/sendgrid` para os eventos de entrega, bounce e dropped e configure a chave pública gerada pelo SendGrid. Mantenha credenciais fora do repositório.

Execute as migrações no ambiente de implantação e use uma fila persistente, por exemplo `QUEUE_CONNECTION=database`. Mantenha o scheduler ativo com `php artisan schedule:work` ou com cron executando `php artisan schedule:run` a cada minuto. Execute workers supervisionados para as filas:

```bash
php artisan queue:work --queue=messages-sms,messages-whatsapp,messages-email --timeout=45
```

O `retry_after` da conexão deve ser maior que o timeout do worker; reinicie os workers após cada implantação. Para produção, dimensione e monitore workers por canal, atraso das filas, jobs falhos, entregas `unknown` e entregas `accepted` sem callback. Não use `QUEUE_CONNECTION=sync` em produção.

As entregas são persistidas antes do enfileiramento e podem ser reenfileiradas se o processo de despacho for interrompido. Apenas respostas HTTP 429 são tentadas novamente automaticamente, com intervalo crescente. Erros de conexão, erros 5xx e interrupções durante o envio ficam como `unknown`, pois a mensagem pode ter sido aceita pelo provedor; não reenvie sem investigar. Depois de confirmar o resultado diretamente no provedor, um operador pode registrar `php artisan messages:resolve-delivery <uuid> delivered` ou `failed`. A operação gera um registro no log. Mensagens antigas que já estavam em `sending` antes desta funcionalidade exigem investigação e reconciliação manual.

O endpoint de detalhes da mensagem mostra as entregas sem expor o destino. O status agregado passa a `sent` somente após confirmação de todas, `partial` quando há entregas e falhas, e `failed` quando todas falham ou não há destinatários. Entregas `accepted` e `unknown` mantêm a mensagem em `sending` até o callback ou a reconciliação. Cancelamento só é permitido enquanto a mensagem está ativa; após começar o envio não é possível garanti-lo. O envio por esses canais não garante entrega imediata e não substitui serviços de emergência.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
