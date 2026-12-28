<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Encoding;

use SplObjectStorage;
use Throwable;

final readonly class ResolvedObjects
{
    /** @param SplObjectStorage<object, mixed> $forms */
    private function __construct(private SplObjectStorage $forms, private ObjectForm $objectForm)
    {
    }

    public static function through(ObjectForm $objectForm): ResolvedObjects
    {
        return new ResolvedObjects(forms: new SplObjectStorage(), objectForm: $objectForm);
    }

    public function resolve(object $subject, Resolution $resolution): mixed
    {
        if ($this->forms->offsetExists($subject)) {
            return $this->forms[$subject];
        }

        $this->forms[$subject] = $subject;

        try {
            $form = $this->objectForm->of(subject: $subject);
        } catch (Throwable) {
            return $subject;
        }

        $visible = $form === $subject ? get_object_vars($subject) : $form;
        $resolved = $resolution->resolve(value: $visible);

        $this->forms[$subject] = match (true) {
            $form !== $subject     => $resolved,
            $resolved === $visible => $subject,
            default                => (object)$resolved
        };

        return $this->forms[$subject];
    }
}
