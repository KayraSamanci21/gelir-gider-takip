<?php
/**
 * Uygulama genelinde kullanılan istisna sınıfları.
 * (StorageException, JsonFile.php içinde tanımlıdır.)
 */

class ValidationException extends RuntimeException
{
    /** @var array<string, string> */
    private $errors;

    /**
     * @param array<string, string> $errors Alan adı => hata mesajı
     */
    public function __construct(array $errors, string $message = 'Lütfen formdaki hataları düzeltin.')
    {
        parent::__construct($message);
        $this->errors = $errors;
    }

    /** @return array<string, string> */
    public function getErrors(): array
    {
        return $this->errors;
    }
}

class NotFoundException extends RuntimeException
{
}

/**
 * Çakışma (ör. aynı ay ve kategori için ikinci bütçe limiti). API'de HTTP 409 olarak döner.
 */
class ConflictException extends RuntimeException
{
    /** @var array<string, mixed> */
    private $payload;

    /**
     * @param array<string, mixed> $payload Yanıta eklenecek ek bilgiler
     */
    public function __construct(string $message, array $payload = [])
    {
        parent::__construct($message);
        $this->payload = $payload;
    }

    /** @return array<string, mixed> */
    public function getPayload(): array
    {
        return $this->payload;
    }
}
