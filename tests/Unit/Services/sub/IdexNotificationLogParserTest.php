<?php

namespace Tests\Unit\Services\sub;

use App\Services\sub\IdexNotificationLogParser;
use Carbon\Carbon;
use Tests\TestCase;

class IdexNotificationLogParserTest extends TestCase
{
    private const SAMPLE_LOG = <<<'LOG'
[2026-08-01 02:39:14] local.DEBUG: input
Array
(
    [ChannelID] => 231062
    [OperatorID] => 42001
    [RequestID] => 18666372208a4b37ae04b24f331097b8
    [MSISDN] => 966500000006
    [Status] => RSC-BL
    [ServiceID] => 109437
    [Price] => 2
)

[2026-08-02 02:29:00] local.DEBUG: input
Array
(
    [ChannelID] => 231062
    [OperatorID] => 42001
    [RequestID] => 0831945764c34230b81b75da7c558a4f
    [MSISDN] => 966500000006
    [Status] => RFL-BL
    [ServiceID] => 109437
    [Price] => 2
)

[2026-08-04 07:47:42] local.DEBUG: input
Array
(
    [User] => 0
    [Password] => 0
    [ChannelID] => 200001
    [OperatorID] => 42003
    [RequestID] => 3854419
    [MSISDN] => 966544660609
    [MSISDNAlias] => 1000174148512532
    [Status] => ACT-SB
    [ServiceID] => 9090
    [Price] => 3.0
    [isTry] => false
)

LOG;

    private IdexNotificationLogParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new IdexNotificationLogParser();
    }

    public function test_parseContent_extracts_all_entries(): void
    {
        $events = $this->parser->parseContent(self::SAMPLE_LOG);

        $this->assertCount(3, $events);
        $this->assertSame('966500000006', $events[0]['msisdn']);
        $this->assertSame('231062', $events[0]['channelId']);
        $this->assertSame('RSC-BL', $events[0]['status']);
        $this->assertSame(2.0, $events[0]['price']);
        $this->assertTrue($events[0]['time']->equalTo(Carbon::parse('2026-08-01 02:39:14')));
    }

    public function test_parseContent_handles_fractional_price(): void
    {
        $events = $this->parser->parseContent(self::SAMPLE_LOG);

        $this->assertSame(3.0, $events[2]['price']);
    }

    public function test_parseContent_returns_empty_for_garbage_input(): void
    {
        $this->assertSame([], $this->parser->parseContent('not a log file at all'));
    }

    public function test_latestEventTime_returns_the_most_recent_matching_status(): void
    {
        $events = $this->parser->parseContent(self::SAMPLE_LOG);

        $latest = $this->parser->latestEventTime($events, '966500000006', ['RSC-BL', 'RFL-BL', 'BLD-SB']);

        $this->assertTrue($latest->equalTo(Carbon::parse('2026-08-02 02:29:00')));
    }

    public function test_latestEventTime_returns_null_when_no_match(): void
    {
        $events = $this->parser->parseContent(self::SAMPLE_LOG);

        $this->assertNull($this->parser->latestEventTime($events, '966500000000', ['RSC-BL']));
    }

    public function test_medianPriceByChannel_computes_median_per_channel(): void
    {
        $log = self::SAMPLE_LOG . <<<'LOG'
[2026-08-05 02:39:14] local.DEBUG: input
Array
(
    [ChannelID] => 231062
    [OperatorID] => 42001
    [RequestID] => aaa
    [MSISDN] => 966500000001
    [Status] => RSC-BL
    [ServiceID] => 109437
    [Price] => 4
)

LOG;
        $events = $this->parser->parseContent($log);

        $medians = $this->parser->medianPriceByChannel($events);

        // channel 231062 has RSC-BL prices [2, 4] -> median 3
        $this->assertSame(3.0, $medians['231062']);
    }
}
