<?php

namespace WebPConvert\Options;

use WebPConvert\Options\BooleanOption;
use WebPConvert\Options\Exceptions\InvalidOptionValueException;

/**
 * Boolean option that may also be null (meaning "not set").
 *
 * Used for options whose effective default depends on something else (for
 * example the source type), so an explicit user choice can be told apart
 * from the absence of one.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.10.0
 */
class BooleanOrNullOption extends BooleanOption
{
    protected $schemaType = ['boolean', 'null'];

    public function check()
    {
        $valueType = gettype($this->getValue());
        if (!in_array($valueType, ['boolean', 'NULL'], true)) {
            throw new InvalidOptionValueException(
                'The "' . $this->id . '" option must be either boolean or NULL. ' .
                    'You however provided a value of type: ' . $valueType
            );
        }
    }

    public function getValueForPrint()
    {
        if (gettype($this->getValue()) == 'NULL') {
            return 'null (not set)';
        }
        return parent::getValueForPrint();
    }
}
