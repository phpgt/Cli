<?php
namespace GT\Cli\Test;

use GT\Cli\Palette;
use GT\Cli\Stream;
use GT\Cli\StreamName;
use GT\Cli\TextFormat;
use PHPUnit\Framework\TestCase;

class StreamTest extends TestCase {
	public function testSetStream_getStreams() {
		$tmp = implode(DIRECTORY_SEPARATOR, [
			sys_get_temp_dir(),
			"phpgt",
			"cli-stream",
		]);
		if(!is_dir($tmp)) {
			mkdir($tmp, 0775, true);
		}

		$inPath = implode(DIRECTORY_SEPARATOR, [$tmp, "in"]);
		$outPath = implode(DIRECTORY_SEPARATOR, [$tmp, "out"]);
		$errPath = implode(DIRECTORY_SEPARATOR, [$tmp, "err"]);
		touch($inPath);
		touch($outPath);
		touch($errPath);

		$stream = new Stream(
			$inPath,
			$outPath,
			$errPath
		);

		$in = $stream->getInStream();
		$out = $stream->getOutStream();
		$err = $stream->getErrorStream();

		self::assertEquals($inPath, $in->getRealPath());
		self::assertEquals($outPath, $out->getRealPath());
		self::assertEquals($errPath, $err->getRealPath());

		$stream = $in = $out = $err = null;
		foreach(scandir($tmp) as $file) {
			if($file[0] === ".") {
				continue;
			}

			$fullPath = implode(DIRECTORY_SEPARATOR, [
				$tmp,
				$file,
			]);
			unlink($fullPath);
		}
		rmdir($tmp);
	}

	public function testWrite() {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$out = $stream->getOutStream();
		$stream->write("test");
		$out->rewind();
		self::assertEquals("test", $out->fread(1024));
	}

	public function testWriteLine() {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$out = $stream->getOutStream();
		$stream->writeLine("test");
		$out->rewind();
		self::assertMatchesRegularExpression(
			"/^test\r?\n$/",
			$out->fread(1024)
		);
	}

	public function testWrite_toError() {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$out = $stream->getOutStream();
		$err = $stream->getErrorStream();

		$stream->write("this should go to error", StreamName::ERROR);
		$out->rewind();
		$err->rewind();
		self::assertEmpty($out->fread(1024));
		self::assertEquals("this should go to error", $err->fread(1024));
	}

	public function testWrite_toIn() {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$in = $stream->getInStream();

		$stream->write("can't write to stdin", StreamName::IN);
		$in->rewind();
		self::assertEmpty($in->fread(1024));
	}

	public function testWrite_requiresStreamNameEnum():void {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$this->expectException(\TypeError::class);
		$stream->write("this does not exist", "nothing");
	}

	public function testWriteLine_requiresStreamNameEnum():void {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$this->expectException(\TypeError::class);
		$stream->writeLine("this does not exist", "nothing");
	}

	public function testWriteLine_repeatingLineSuppressed():void {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory",
		);
		$out = $stream->getOutStream();

		for($i = 1; $i <= 10; $i++) {
			$stream->writeLine(
				"This is message $i, and should appear individually."
			);
		}

		for($i = 1; $i <= 5; $i++) {
			$stream->writeLine(
				"This message is sent 5 times but should only appear once."
			);
		}

		for($i = 11; $i <= 20; $i++) {
			$stream->writeLine(
				"This is message $i, and should appear after the "
				. "repeating message individually."
			);
		}

		$out->rewind();
		$fullStreamContents = $out->fread(1024);

		self::assertSame(
			10,
			substr_count($fullStreamContents, "should appear individually"),
			"Unique messages should appear individually"
		);
		self::assertSame(
			1,
			substr_count($fullStreamContents, "should only appear once"),
			"Similar messages should only appear once"
		);
		self::assertSame(4, substr_count($fullStreamContents, Stream::REPEAT_CHAR));
	}

	public function testWrite_repeatingLinesSuppressed():void {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory",
		);
		$out = $stream->getOutStream();

		$stream->writeBufferedLines("repeat");
		$stream->writeBufferedLines(" me\nrepeat me\n");
		$stream->writeBufferedLines("repeat me\nunique\n");

		$out->rewind();
		self::assertSame(
			"repeat me\n" . Stream::REPEAT_CHAR . Stream::REPEAT_CHAR . "\nunique\n",
			$out->fread(1024)
		);
	}

	public function testWrite_bufferedPartialLines():void {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory",
		);
		$out = $stream->getOutStream();

		$stream->writeBufferedLines("partial");
		$out->rewind();
		self::assertSame("", $out->fread(1024));

		$stream->writeBufferedLines(" line\n");
		$out->rewind();
		self::assertSame("partial line\n", $out->fread(1024));
	}

	public function testWriteLine_withTemporaryPalette() {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$out = $stream->getOutStream();
		$stream->writeLine("test", StreamName::OUT, Palette::GREEN);
		$out->rewind();
		self::assertMatchesRegularExpression(
			"/^\e\\[32mtest\r?\n\e\\[0m$/",
			$out->fread(1024)
		);
	}

	public function testWriteLine_withPersistentPalette() {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$out = $stream->getOutStream();

		$stream->setOutputPalette(Palette::RED, Palette::BLACK);
		$stream->writeLine("first");
		$stream->resetOutputPalette();
		$stream->writeLine("second");

		$out->rewind();
		self::assertMatchesRegularExpression(
			"/^\e\\[31;40mfirst\r?\n\e\\[0msecond\r?\n$/",
			$out->fread(1024)
		);
	}

	public function testSetOutputFormat_replaceAndReset():void {
		$stream = new Stream("php://memory", "php://memory", "php://memory");
		$out = $stream->getOutStream();

		$stream->setOutputFormat(TextFormat::BOLD);
		$stream->write("first");
		$stream->write("second");
		$stream->setOutputFormat(TextFormat::ITALIC, TextFormat::UNDERLINE);
		$stream->write("third");
		$stream->resetOutputFormat();
		$stream->write("plain");

		$out->rewind();
		self::assertSame(
			"\e[1mfirst\e[0m\e[1msecond\e[0m\e[3;4mthird\e[0mplain",
			$out->fread(1024)
		);
	}

	public function testWrapInFormatting_withNoFormattingReturnsMessage():void {
		$stream = new Stream(
			"php://memory",
			"php://memory",
			"php://memory"
		);
		$reflection = new \ReflectionClass($stream);
		$method = $reflection->getMethod("wrapInFormatting");

		$output = $method->invoke($stream, "plain", null, null);
		self::assertSame("plain", $output);
	}

}
