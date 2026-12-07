<?php

namespace Tests\Unit;

use App\Services\Sap\SapMetadata;
use Tests\TestCase;

class SapMetadataV2Test extends TestCase
{
    private function xml(): string
    {
        return '<Edmx><Schema Namespace="SAPB1"><EntityType Name="Base"><Property Name="DocEntry" Type="Edm.Int32"/></EntityType><ComplexType Name="PaymentInvoice"><Property Name="DocEntry" Type="Edm.Int32"/><Property Name="SumApplied" Type="Edm.Decimal"/></ComplexType><EntityType Name="Payment" BaseType="SAPB1.Base"><Property Name="PaymentInvoices" Type="Collection(SAPB1.PaymentInvoice)"/></EntityType><EntityType Name="JE"><Property Name="JdtNum" Type="Edm.Int32"/></EntityType><EntityType Name="COA"><Property Name="Code" Type="Edm.String"/></EntityType><EntityContainer><EntitySet Name="IncomingPayments" EntityType="SAPB1.Payment"/><EntitySet Name="JournalEntries" EntityType="SAPB1.JE"/><EntitySet Name="ChartOfAccounts" EntityType="SAPB1.COA"/></EntityContainer></Schema></Edmx>';
    }

    public function test_metadata_resolves_inheritance_and_actual_nested_properties_without_inventing_link_date(): void
    {
        $parsed = app(SapMetadata::class)->parse($this->xml());
        $this->assertSame('Edm.Int32', $parsed['IncomingPayments']['properties']['DocEntry']);
        $this->assertSame('Edm.Decimal', $parsed['IncomingPayments']['collections']['PaymentInvoices']['SumApplied']);
        $this->assertArrayNotHasKey('LinkDate', $parsed['IncomingPayments']['collections']['PaymentInvoices']);
        $this->assertArrayNotHasKey('DownPayments', $parsed);
    }

    public function test_external_entities_are_refused(): void
    {
        $this->expectExceptionMessage('SAP_METADATA_UNSAFE');
        app(SapMetadata::class)->parse('<!DOCTYPE x [<!ENTITY x SYSTEM "file:///private">]><Edmx/>');
    }

    public function test_missing_required_entity_is_not_treated_as_supported(): void
    {
        $this->expectExceptionMessage('SAP_METADATA_REQUIRED_ENTITIES');
        app(SapMetadata::class)->parse('<Edmx/>');
    }

    public function test_inheritance_cycle_is_bounded(): void
    {
        $this->expectExceptionMessage('SAP_METADATA_TYPE_UNPROVEN');
        app(SapMetadata::class)->parse(str_replace('Name="Base"', 'Name="Base" BaseType="SAPB1.Payment"', $this->xml()));
    }
}
