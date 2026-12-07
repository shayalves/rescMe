<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
</head>
<body>
    <p>Use o código abaixo para recuperar sua conta:</p>
    <h1 style="letter-spacing: 4px;">{{ $code }}</h1>
    <p>O código expira em {{ $expiresInMinutes }} minutos e pode ser usado uma única vez.</p>
    <p>Se você não solicitou essa recuperação, ignore este e-mail.</p>
</body>
</html>
