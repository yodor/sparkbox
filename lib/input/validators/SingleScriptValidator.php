<?php
include_once("input/validators/EmptyValueValidator.php");
include_once("utils/language.php");

/**
 * A name typed in one alphabet per word: a word that mixes Latin and Cyrillic letters is refused - the look-alike
 * letters (А/A, С/C, Е/E, О/O, Р/P, Т/T, Х/X ...) typed from the other keyboard look right but break the search and
 * the addresses (the slugs). Words are split at anything that is not a letter, so 'LED-лампа' or 'iPhone 15 Про' are
 * fine. The required check of EmptyValueValidator first.
 */
class SingleScriptValidator extends EmptyValueValidator
{
    public function validate(DataInput $input) : void
    {
        parent::validate($input);

        SingleScriptValidator::Check((string)$input->getValue());
    }

    /**
     * The same check of a text that is not in a form (the store admin boards)
     * @throws Exception a word mixes Latin and Cyrillic letters
     */
    public static function Check(string $value) : void
    {
        foreach (preg_split("/\\P{L}+/u", $value, -1, PREG_SPLIT_NO_EMPTY) ?: array() as $word) {
            if (preg_match("/\\p{Latin}/u", $word) && preg_match("/\\p{Cyrillic}/u", $word)) {
                throw new Exception(tr("The word '%s' mixes Latin and Cyrillic letters", $word));
            }
        }
    }
}
