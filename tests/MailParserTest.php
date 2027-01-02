<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Mail_Parser;

/**
 * Reading raw emails and cutting the quoted conversation from replies.
 */
class MailParserTest extends TestCase {

	const LINE = '## Write above this line to reply by email ##';

	private function reply( $text ) {
		return Mail_Parser::split_reply( $text )[0];
	}

	public function test_encoded_headers_text_and_files() {
		$raw = implode(
			"\r\n",
			array(
				'From: =?UTF-8?Q?Andr=C3=A9_M=C3=BCller?= <andre@example.com>',
				'Subject: =?UTF-8?B?' . base64_encode( 'Größe ' ) . "?=\r\n =?UTF-8?Q?=26_Preis?=",
				'Content-Type: multipart/mixed; boundary="out=er"',
				'',
				'Ignore this line',
				'--out=er',
				'Content-Type: multipart/alternative; boundary=inner',
				'',
				'--inner',
				'Content-Type: text/plain; charset=iso-8859-1',
				'Content-Transfer-Encoding: quoted-printable',
				'',
				'Caf=E9 is a very long=',
				' line',
				'--inner',
				'Content-Type: text/html; charset=utf-8',
				'',
				'<p>HTML version</p>',
				'--inner--',
				'--out=er',
				'Content-Type: application/pdf; name="x.pdf"',
				"Content-Disposition: attachment; filename*0*=utf-8''Rechnung%20; filename*1*=%C3%BC.pdf",
				'Content-Transfer-Encoding: base64',
				'',
				chunk_split( base64_encode( 'PDF DATA' ) ),
				'--out=er--',
				'',
			)
		);
		$mail = Mail_Parser::parse( $raw );
		$this->assertSame( 'andre@example.com', $mail['from_email'] );
		$this->assertSame( 'André Müller', $mail['from_name'] );
		$this->assertSame( 'Größe & Preis', $mail['subject'] );
		$this->assertSame( 'Café is a very long line', $mail['text'] );
		$this->assertCount( 1, $mail['files'] );
		$this->assertSame( 'Rechnung ü.pdf', $mail['files'][0]['name'] );
		$this->assertSame( 'PDF DATA', $mail['files'][0]['content'] );
	}

	public function test_html_only_email_becomes_text() {
		$mail = Mail_Parser::parse( "From: a@example.com\nContent-Type: text/html\n\n<style>p{}</style><div>Hello&nbsp;there</div><div>Second <b>line</b></div><blockquote><div>Old text</div></blockquote><script>alert(1)</script>" );
		$this->assertSame( "Hello there\nSecond line\n\n> Old text", preg_replace( "/\n{2,}/", "\n\n", $mail['text'] ) );
	}

	public function test_a_name_cannot_pretend_to_be_the_address() {
		$mail = Mail_Parser::parse( "From: \"victim@example.com\" <attacker@example.com>\n\nHi" );
		$this->assertSame( 'attacker@example.com', $mail['from_email'] );
	}

	public function test_broken_emails_do_not_fail() {
		foreach ( array( '', "\n\n", 'no headers', "Content-Type: multipart/mixed\n\nx", "Content-Type: text/plain; charset=nonsense\n\n\xff\xfe", str_repeat( "Content-Type: multipart/mixed; boundary=a\n\n--a\n", 50 ) ) as $raw ) {
			$mail = Mail_Parser::parse( $raw );
			$this->assertSame( 1, preg_match( '//u', $mail['text'] ) );
		}
	}

	public function test_gmail_reply() {
		$this->assertSame( "Yes please.\n\nThanks", $this->reply( "Yes please.\n\nThanks\n\nOn Mon, Dec 28, 2026 at 3:04 PM Support Team Name <\ntickets@example.com> wrote:\n\n> " . self::LINE . "\n>\n> Hi Casey\n" ) );
	}

	public function test_intro_line_broken_before_the_address() {
		$this->assertSame( 'Thanks', $this->reply( "Thanks\n\nOn Mon, Dec 28, 2026 at 3:04 PM Support\n<tickets@example.com> wrote:\n\n> Hi" ) );
	}

	public function test_gmail_reply_in_another_language() {
		$this->assertSame( 'Ja bitte', $this->reply( "Ja bitte\n\nAm Mo., 28. Dez. 2026 um 15:04 Uhr schrieb Support <tickets@example.com>:\n\n> " . self::LINE . "\n> Hallo" ) );
	}

	public function test_apple_mail_reply() {
		$this->assertSame( 'Works now', $this->reply( "Works now\n\n> On 28 Dec 2026, at 15:04, Support <tickets@example.com> wrote:\n> \n> " . self::LINE . "\n> Hi" ) );
	}

	public function test_outlook_reply() {
		$this->assertSame( 'It still fails', $this->reply( "It still fails\n\n________________________________\nFrom: Support <tickets@example.com>\nSent: Monday, December 28, 2026 3:04 PM\nTo: Casey <casey@example.com>\nSubject: Re: [ABCDEF] Printer\n\n" . self::LINE . "\nHi Casey" ) );
	}

	public function test_our_line_works_without_any_known_quote_style() {
		$this->assertSame( 'Kiitos', $this->reply( "Kiitos\n\n" . self::LINE . "\nHei" ) );
	}

	public function test_answers_between_the_quoted_lines_are_kept() {
		$text = "See below\n\n> Did you restart?\nYes, twice\n> Which model?\nX200";
		$this->assertSame( $text, $this->reply( $text ) );
	}

	public function test_normal_text_is_not_cut() {
		foreach ( array( "Steps:\n1. Open it\nThe error at 10:30 says:\nNo paper", "From: the menu I pick print\nthen it stops", 'Is 5 > 3?' ) as $text ) {
			$this->assertSame( $text, $this->reply( $text ) );
		}
	}

	public function test_the_cut_part_is_returned() {
		list( , $quoted ) = Mail_Parser::split_reply( "New\n\n> Old" );
		$this->assertSame( '> Old', $quoted );
	}
}
