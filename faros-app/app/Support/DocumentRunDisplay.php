<?php
namespace App\Support;
/** UI metadata from a fully verified run; deliberately not a financial model. */
final class DocumentRunDisplay
{
    public function __construct(private array $fields,public readonly array $payload){}
    public function __get(string $name):mixed{return $this->fields[$name]??null;}
    public function __isset(string $name):bool{return isset($this->fields[$name]);}
}
