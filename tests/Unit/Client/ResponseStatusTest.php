<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\HttpResponseUnsuccessful;
use TinyBlocks\Http\Exceptions\StatusCodeIsUnnamed;

final class ResponseStatusTest extends TestCase
{
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    #[DataProvider('statusRanges')]
    public function testFromWhenStatusGivenThenClassifiesItsRange(int $status, bool $isSuccess, bool $isError): void
    {
        /** @Given a response carrying the status */
        $psrResponse = $this->factory->createResponse($status);

        /** @When wrapping the PSR response */
        $response = Response::from(response: $psrResponse);

        /** @Then the success classification matches the range */
        self::assertSame($isSuccess, $response->isSuccess());

        /** @And the error classification matches the range */
        self::assertSame($isError, $response->isError());
    }

    #[DataProvider('recognizedCodes')]
    public function testRecognizedCodeWhenStatusGivenThenNeverFails(int $status, Code $expected): void
    {
        /** @Given a wrapped response carrying the status */
        $response = Response::from(response: $this->factory->createResponse($status));

        /** @When asking for the code to decide with */
        $code = $response->recognizedCode();

        /** @Then it is the named code, or the one of the class of the status */
        self::assertSame($expected, $code);
    }

    public function testFromWhenUnnamedStatusGivenThenExposesTheInteger(): void
    {
        /** @Given a 520 response, a status the Code enum does not name */
        $psrResponse = $this->factory->createResponse(520);

        /** @When wrapping the PSR response */
        $response = Response::from(response: $psrResponse);

        /** @Then the integer status is exposed */
        self::assertSame(520, $response->statusCode());
    }

    public function testOrFailWhenNamedErrorStatusGivenThenCarriesTheInteger(): void
    {
        /** @Given a wrapped 404 response */
        $response = Response::from(response: $this->factory->createResponse(404));

        try {
            /** @When requiring a successful status via orFail */
            $response->orFail();
            self::fail('HttpResponseUnsuccessful was expected.');
        } catch (HttpResponseUnsuccessful $exception) {
            /** @Then the exception carries the integer status */
            self::assertSame(404, $exception->statusCode());

            /** @And the exception carries the named code */
            self::assertSame(Code::NOT_FOUND, $exception->code());
        }
    }

    public function testUnsuccessfulWhenCreatedFromACodeThenCarriesItsStatus(): void
    {
        /** @Given the body of an unsuccessful response */
        $body = Body::fromArray(data: ['error' => 'missing']);

        /** @When a transport of the consumer describes the failure from a named code */
        $failure = HttpResponseUnsuccessful::from(code: Code::NOT_FOUND, body: $body);

        /** @Then it carries the status and the body */
        self::assertSame(404, $failure->statusCode());
        self::assertSame($body, $failure->body());
    }

    #[DataProvider('statusRanges')]
    public function testIsSuccessCodeWhenStatusGivenThenAgreesWithTheResponse(
        int $status,
        bool $isSuccess,
        bool $isError
    ): void {
        /** @Given a wrapped response carrying the status */
        $response = Response::from(response: $this->factory->createResponse($status));

        /** @When classifying the same status through the Code helpers */
        $isSuccessCode = Code::isSuccessCode(code: $status);

        /** @Then the success classification agrees with the response and the range */
        self::assertSame([$isSuccess, $isSuccess], [$isSuccessCode, $response->isSuccess()]);

        /** @And the error classification agrees with the response and the range */
        self::assertSame([$isError, $isError], [Code::isErrorCode(code: $status), $response->isError()]);
    }

    public function testOrFailWhenUnnamedErrorStatusGivenThenCarriesTheInteger(): void
    {
        /** @Given a wrapped 520 response */
        $response = Response::from(response: $this->factory->createResponse(520));

        try {
            /** @When requiring a successful status via orFail */
            $response->orFail();
            self::fail('HttpResponseUnsuccessful was expected.');
        } catch (HttpResponseUnsuccessful $exception) {
            /** @Then the exception carries the integer status */
            self::assertSame(520, $exception->statusCode());
        }
    }

    public function testCodeWhenUnnamedStatusGivenThenThrowsStatusCodeIsUnnamed(): void
    {
        /** @Given a wrapped 520 response */
        $response = Response::from(response: $this->factory->createResponse(520));

        /** @Then an exception naming the unnamed status is thrown */
        $this->expectException(StatusCodeIsUnnamed::class);
        $this->expectExceptionMessage('Status code 520 has no named Code case.');

        /** @When asking for the status as a Code */
        $response->code();
    }

    public function testStatusCodeWhenSynthesizedResponseGivenThenMatchesTheCode(): void
    {
        /** @Given a synthesized 201 response */
        $response = Response::with(code: Code::CREATED);

        /** @When reading the integer status */
        $statusCode = $response->statusCode();

        /** @Then it matches the value of the code */
        self::assertSame(201, $statusCode);
    }

    public function testOrFailWhenUnnamedSuccessStatusGivenThenReturnsSameInstance(): void
    {
        /** @Given a wrapped 299 response, a 2xx status the Code enum does not name */
        $response = Response::from(response: $this->factory->createResponse(299));

        /** @When requiring a successful status via orFail */
        $actual = $response->orFail();

        /** @Then the same response instance is returned */
        self::assertSame($response, $actual);
    }

    public function testOrFailWhenUnnamedErrorStatusGivenThenMessageCarriesTheInteger(): void
    {
        /** @Given a wrapped 520 response */
        $response = Response::from(response: $this->factory->createResponse(520));

        /** @Then an exception describing the unnamed status is thrown */
        $this->expectException(HttpResponseUnsuccessful::class);
        $this->expectExceptionMessage('HTTP response returned a non-success status: 520.');

        /** @When requiring a successful status via orFail */
        $response->orFail();
    }

    public function testCodeWhenUnsuccessfulCarriesAnUnnamedStatusThenThrowsStatusCodeIsUnnamed(): void
    {
        /** @Given a wrapped 520 response */
        $response = Response::from(response: $this->factory->createResponse(520));

        /** @And the unsuccessful outcome orFail raises for it */
        try {
            $response->orFail();
            self::fail('HttpResponseUnsuccessful was expected.');
        } catch (HttpResponseUnsuccessful $failure) {
            $unsuccessful = $failure;
        }

        /** @Then an exception telling the status is unnamed is raised */
        $this->expectException(StatusCodeIsUnnamed::class);

        /** @When reading its status as a Code */
        $unsuccessful->code();
    }

    public function testRecognizedCodeWhenUnsuccessfulCarriesAnUnnamedStatusThenIsTheOneOfItsClass(): void
    {
        /** @Given a wrapped 522 response, a status the Code enum does not name */
        $response = Response::from(response: $this->factory->createResponse(522));

        try {
            /** @When requiring a successful status via orFail */
            $response->orFail();
            self::fail('HttpResponseUnsuccessful was expected.');
        } catch (HttpResponseUnsuccessful $exception) {
            /** @Then the exception gives the code of the class of the status */
            self::assertSame(Code::INTERNAL_SERVER_ERROR, $exception->recognizedCode());
        }
    }

    public static function statusRanges(): array
    {
        return [
            'Unnamed informational status' => ['status' => 199, 'isSuccess' => false, 'isError' => false],
            'First success status'         => ['status' => 200, 'isSuccess' => true, 'isError' => false],
            'Last success status'          => ['status' => 299, 'isSuccess' => true, 'isError' => false],
            'First redirection status'     => ['status' => 300, 'isSuccess' => false, 'isError' => false],
            'Unnamed redirection status'   => ['status' => 399, 'isSuccess' => false, 'isError' => false],
            'First client error status'    => ['status' => 400, 'isSuccess' => false, 'isError' => true],
            'Unnamed server error status'  => ['status' => 520, 'isSuccess' => false, 'isError' => true],
            'Last server error status'     => ['status' => 599, 'isSuccess' => false, 'isError' => true]
        ];
    }

    public static function recognizedCodes(): array
    {
        return [
            'Named status'                 => ['status' => 404, 'expected' => Code::NOT_FOUND],
            'Unnamed informational status' => ['status' => 199, 'expected' => Code::CONTINUE],
            'Unnamed success status'       => ['status' => 299, 'expected' => Code::OK],
            'Unnamed redirection status'   => ['status' => 306, 'expected' => Code::MULTIPLE_CHOICES],
            'Unnamed client error status'  => ['status' => 460, 'expected' => Code::BAD_REQUEST],
            'Unnamed server error status'  => ['status' => 599, 'expected' => Code::INTERNAL_SERVER_ERROR],
            'Status outside every class'   => ['status' => 999, 'expected' => Code::INTERNAL_SERVER_ERROR]
        ];
    }
}
