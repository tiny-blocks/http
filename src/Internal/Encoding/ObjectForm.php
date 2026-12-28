<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Encoding;

use BackedEnum;
use JsonSerializable;
use Stringable;
use Throwable;
use TinyBlocks\Mapper\Serializable;
use UnitEnum;

enum ObjectForm: string
{
    case FIELD = 'field';
    case REQUEST = 'request';
    case RESPONSE = 'response';

    public function of(object $subject): mixed
    {
        $isHidden = get_object_vars($subject) === [];
        $isText = $this !== self::RESPONSE && $subject instanceof Stringable && !$subject instanceof Throwable;

        return match (true) {
            $subject instanceof BackedEnum                                => $subject,
            $subject instanceof JsonSerializable && $this !== self::FIELD => $subject->jsonSerialize(),
            $subject instanceof UnitEnum                                  => $subject->name,
            !$isHidden                                                    => $subject,
            $subject instanceof JsonSerializable                          => $subject->jsonSerialize(),
            $subject instanceof Serializable                              => $subject->toArray(),
            default                                                       => $isText ? (string)$subject : $subject
        };
    }
}
