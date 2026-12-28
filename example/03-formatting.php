<?php
use GT\Cli\Application;
use GT\Cli\Argument\ArgumentValueList;
use GT\Cli\Argument\CommandArgumentList;
use GT\Cli\Command\Command;
use GT\Cli\Palette;
use GT\Cli\TextFormat;

chdir(dirname(__DIR__));
require "vendor/autoload.php";

$formattingCommand = new class extends Command {
	public function run(?ArgumentValueList $arguments = null):int {
		$this->output("Single green message", Palette::GREEN);

		$this->setOutputPalette(Palette::RED, Palette::BLACK);
		$this->output("This line uses the default red-on-black palette");
		$this->setOutputPalette(Palette::BLACK, Palette::YELLOW);
		$this->output("What does black on yellow look like?");

		$this->resetOutputPalette();
		$this->output("Palette reset to terminal default");

		$this->setOutputFormat(TextFormat::BOLD);
		$this->output("This line is bold");
		$this->setOutputFormat(TextFormat::ITALIC);
		$this->output("This line is italic");
		$this->setOutputFormat(TextFormat::UNDERLINE);
		$this->output("This line is underlined");

		$this->setOutputPalette(Palette::CYAN);
		$this->setOutputFormat(TextFormat::BOLD, TextFormat::UNDERLINE);
		$this->output("A bold, underlined heading in cyan");
		$this->resetOutputFormat();
		$this->output("The text is still cyan");

		$this->setOutputFormat(TextFormat::ITALIC);
		$this->output("This line is italic and cyan");
		$this->resetOutputPalette();
		$this->output("Still italic in the default colours");
		$this->resetOutputFormat();
		$this->output("Back to plain text");
		return 0;
	}

	public function getName():string {
		return "formatting";
	}

	public function getDescription():string {
		return "Demonstrate output colours and text styles";
	}

	public function getRequiredNamedParameterList():array {
		return [];
	}

	public function getOptionalNamedParameterList():array {
		return [];
	}

	public function getRequiredParameterList():array {
		return [];
	}

	public function getOptionalParameterList():array {
		return [];
	}
};

$app = new Application(
	"Formatting example",
	new CommandArgumentList("formatting", ...$argv),
	$formattingCommand
);
$app->run();
