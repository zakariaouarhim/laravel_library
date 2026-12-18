<?php

namespace Tests\Unit;

use App\Services\DescriptionRewriteService;
use App\Support\DescriptionText;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Shapes taken from live descriptions (books 14, 20, 88, 113, 175, 269). */
class DescriptionTextTest extends TestCase
{
    private const LEADS = "# \$100M LEADS\n## By ALEX HORMOZI\n\n"
        . "Discover how to multiply your leads.\n\n"
        . "You'll uncover proven tactics including:\n\n"
        . "- Rapid customer acquisition\n- Content frameworks\n\n"
        . "Ready? **Grab your copy today.**";

    public function test_blank_lines_make_paragraphs_and_single_breaks_stay(): void
    {
        $html = (string) DescriptionText::html("First line\nsecond line\n\nNext paragraph");

        $this->assertSame("<p>First line<br>second line</p>\n<p>Next paragraph</p>", $html);
    }

    public function test_markdown_becomes_formatting_without_headings(): void
    {
        $html = (string) DescriptionText::html(self::LEADS);

        $this->assertStringStartsWith('<p><strong>$100M LEADS</strong></p>' . "\n" . '<p><strong>By ALEX HORMOZI</strong></p>', $html);
        $this->assertStringContainsString('<ul><li>Rapid customer acquisition</li><li>Content frameworks</li></ul>', $html);
        $this->assertStringContainsString('<p>Ready? <strong>Grab your copy today.</strong></p>', $html);
        $this->assertDoesNotMatchRegularExpression('/<h[1-6]|# |\*/', $html);
    }

    public function test_rules_drop_and_italics_and_bold_lines_render(): void
    {
        $html = (string) DescriptionText::html("**الجريمة والعقاب**\n**تأليف: دوستويفسكي**\n\n---\n\nFrom the author of *It Ends with Us* comes this.");

        $this->assertSame(
            "<p><strong>الجريمة والعقاب</strong><br><strong>تأليف: دوستويفسكي</strong></p>\n"
            . '<p>From the author of <em>It Ends with Us</em> comes this.</p>',
            $html
        );
    }

    public function test_a_list_ends_where_text_resumes(): void
    {
        $html = (string) DescriptionText::html("Learn to:\n- one\n- two\nThen more.");

        $this->assertSame("<p>Learn to:</p>\n<ul><li>one</li><li>two</li></ul>\n<p>Then more.</p>", $html);
    }

    public function test_text_is_escaped_before_tags_go_in(): void
    {
        $html = (string) DescriptionText::html("<script>alert(1)</script> **<b>x</b>** a * b * c \"q\"");

        $this->assertSame('<p>&lt;script&gt;alert(1)&lt;/script&gt; <strong>&lt;b&gt;x&lt;/b&gt;</strong> a * b * c &quot;q&quot;</p>', $html);
    }

    public function test_empty_text_gives_nothing(): void
    {
        $this->assertSame('', (string) DescriptionText::html(null));
        $this->assertSame('', (string) DescriptionText::html("  \n---\n"));
        $this->assertSame('', DescriptionText::plain(''));
    }

    public function test_plain_drops_headings_and_marks_on_one_line(): void
    {
        $this->assertSame(
            "Discover how to multiply your leads. You'll uncover proven tactics including: Rapid customer acquisition Content frameworks Ready? Grab your copy today.",
            DescriptionText::plain(self::LEADS)
        );
        $this->assertSame('From the author of It Ends with Us comes this.', DescriptionText::plain("# Title\n\n---\nFrom the author of *It Ends with Us* comes <b>this</b>."));
    }

    public function test_direction_follows_the_script(): void
    {
        $this->assertSame('ltr', DescriptionText::direction(self::LEADS));
        $this->assertSame('ltr', DescriptionText::direction('Un roman sur « Paris » de Hugo.'));
        $this->assertSame('rtl', DescriptionText::direction('رواية IT ENDS WITH US لكولين هوفر، عن ليلي التي تبدأ حياة جديدة في بوسطن.'));
        $this->assertSame('rtl', DescriptionText::direction(null));
    }

    public function test_rewrite_service_drops_a_heading_the_model_puts_on_top(): void
    {
        config(['services.anthropic.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['text' => "# Caught Up – Rewritten Description\n## By Navessa Allen\n\nBody text.\n\n# Not a top heading"]],
        ])]);

        $result = app(DescriptionRewriteService::class)->rewrite('Caught Up', null, 'Original.', 'english');

        $this->assertTrue($result['ok']);
        $this->assertSame("Body text.\n\n# Not a top heading", $result['text']);
    }
}
