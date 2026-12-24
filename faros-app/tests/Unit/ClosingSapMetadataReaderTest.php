<?php

namespace Tests\Unit;

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingSapMetadataReader;
use App\Services\Sap\SapClient;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Tests\TestCase;

class ClosingSapMetadataReaderTest extends TestCase
{
    public function test_paginated_metadata_is_bounded_source_bound_and_whitelisted(): void
    {
        $source = \Mockery::mock(SapDataSource::class)->makePartial();
        $source->forceFill(['id' => 901, 'company_id' => 901, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC', 'version' => 1, 'is_active' => true, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2']);
        $source->shouldReceive('fresh')->once()->andReturn($source);
        $actor = (new User)->forceFill(['id' => 901]);
        $this->mock(AccessControl::class)->shouldReceive('authorize')->twice()->with($actor, 'sap.connection.manage');
        $this->mock(ClosingAccess::class)->shouldReceive('authorize')->times(6);
        $client = $this->mock(SapClient::class);
        $client->shouldReceive('session')->once()->andReturnUsing(fn ($s, $call) => $call($client));
        $reply = fn ($body) => new Response(new PsrResponse(200, [], json_encode($body, JSON_THROW_ON_ERROR)));
        $filter = "TableName eq 'OACT' or TableName eq 'AACT'";
        $client->shouldReceive('send')->once()->with($source, 'GET', 'UserFieldsMD', ['$filter' => $filter, '$orderby' => 'TableName,FieldID'], 50)
            ->andReturn($reply(['value' => [['TableName' => 'OACT', 'FieldID' => 1, 'Name' => 'SYNTH_FLAG', 'Description' => 'Synthetic', 'DefaultValue' => 'N', 'NotAllowed' => 'secret']], '@odata.nextLink' => 'UserFieldsMD?$skip=1']));
        $client->shouldReceive('send')->once()->with($source, 'GET', 'UserFieldsMD', ['$filter' => $filter, '$orderby' => 'TableName,FieldID', '$skip' => '1'], 50)
            ->andReturn($reply(['value' => [['TableName' => 'AACT', 'FieldID' => 1, 'Name' => 'SYNTH_FLAG']]]));
        $client->shouldReceive('send')->once()->with($source, 'GET', 'CashFlowLineItems', ['$orderby' => 'LineItemID'], 50)
            ->andReturn($reply(['value' => [['LineItemID' => 2, 'LineItemName' => 'Synthetic']]]));
        $out = app(ClosingSapMetadataReader::class)->read($actor, $source);
        $this->assertCount(2, $out['UserFieldsMD']['rows']);
        $this->assertArrayNotHasKey('NotAllowed', $out['UserFieldsMD']['rows'][0]);
        $this->assertSame('READ', $out['CashFlowLineItems']['status']);
    }

    public function test_unrelated_table_duplicate_identity_and_cross_origin_pagination_are_refused(): void
    {
        $source = (new SapDataSource)->forceFill(['base_url' => 'https://erp.example.invalid:50000/b1s/v2']);
        $method = new \ReflectionMethod(ClosingSapMetadataReader::class, 'collection');
        foreach ([['value' => [['TableName' => 'OCRD', 'FieldID' => 1]]],
            ['value' => [['TableName' => 'OACT']]],
            ['value' => [['TableName' => 'OACT', 'FieldID' => 1], ['TableName' => 'OACT', 'FieldID' => 1]]],
            ['value' => [['TableName' => 'OACT', 'FieldID' => 1]], '@odata.nextLink' => 'https://other.invalid/b1s/v2/UserFieldsMD?$skip=1']] as $body) {
            $client = \Mockery::mock(SapClient::class);
            $client->shouldReceive('send')->once()->andReturn(new Response(new PsrResponse(200, [], json_encode($body))));
            try {
                $method->invoke(new ClosingSapMetadataReader, $client, $source, 'UserFieldsMD', []);
                $this->fail('Unsafe collection accepted');
            } catch (\DomainException $e) {
                $this->assertContains($e->getMessage(), ['CLOSING_METADATA_COLLECTION_INVALID', 'SAP_PAGINATION_ORIGIN']);
            }
        }
    }
}
