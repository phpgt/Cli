<?php
namespace GT\Cli\Command;

use GT\Cli\Argument\Argument;
use GT\Cli\Argument\ArgumentList;
use GT\Cli\Argument\ArgumentValueList;
use GT\Cli\Argument\CommandArgument;
use GT\Cli\Argument\InvalidArgumentException;
use GT\Cli\Argument\LongOptionArgument;
use GT\Cli\Argument\NamedArgument;
use GT\Cli\Argument\NotEnoughArgumentsException;
use GT\Cli\Argument\ShortOptionArgument;
use GT\Cli\Parameter\MissingRequiredParameterException;
use GT\Cli\Parameter\MissingRequiredParameterValueException;
use GT\Cli\Parameter\NamedParameter;
use GT\Cli\Parameter\Parameter;
use GT\Cli\Palette;
use GT\Cli\ProgressBar;
use GT\Cli\Stream;
use GT\Cli\StreamName;
use GT\Cli\TextFormat;

/** @SuppressWarnings("PHPMD.ExcessiveClassComplexity")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
abstract class Command {
	protected ?Stream $stream;

	public function setStream(?Stream $stream = null):void {
		$this->stream = $stream;
	}

	abstract public function run(?ArgumentValueList $arguments = null):int;

	abstract public function getName():string;

	abstract public function getDescription():string;

	/** @return  NamedParameter[] */
	abstract public function getRequiredNamedParameterList():array;

	/** @return  NamedParameter[] */
	abstract public function getOptionalNamedParameterList():array;

	/** @return  Parameter[] */
	abstract public function getRequiredParameterList():array;

	/** @return  Parameter[] */
	abstract public function getOptionalParameterList():array;

	public function getUsage(bool $includeDocumentation = false):string {
		$message = "Usage: ";
		$message .= $this->getName();

		$documentation = [];

		$this->appendUsageRequiredNamedParameterList($message, $documentation);
		$this->appendUsageOptionalNamedParameterList($message, $documentation);
		$this->appendUsageRequiredParameterList($message, $documentation);
		$this->appendUsageOptionalParameterList($message, $documentation);
		if($includeDocumentation && !empty($documentation)) {
			$this->appendDocumentation($message, $documentation);
		}

		return $message;
	}

	public function checkArguments(ArgumentList $argumentList):void {
		$argumentList->bindParameters($this->getOptionParameterList());
		$numRequiredNamedParameters = count(
			$this->getRequiredNamedParameterList()
		);

		$passedNamedArguments = 0;
		foreach($argumentList as $argument) {
			if($argument instanceof NamedArgument) {
				$passedNamedArguments++;
			}
		}

		if($passedNamedArguments < $numRequiredNamedParameters) {
			throw new NotEnoughArgumentsException(
				"Passed: $passedNamedArguments "
				. "required: $numRequiredNamedParameters"
			);
		}

		foreach($this->getRequiredParameterList() as $parameter) {
			if(!$argumentList->contains($parameter)) {
				throw new MissingRequiredParameterException(
					$parameter
				);
			}

			if($parameter->takesValue()) {
				$value = $argumentList->getValueForParameter(
					$parameter
				);
				if(is_null($value)) {
					throw new MissingRequiredParameterValueException(
						$parameter
					);
				}
			}
		}

		$this->checkOptionArguments($argumentList);
	}

	/** @SuppressWarnings("PHPMD.CyclomaticComplexity") */
	public function getArgumentValueList(
		ArgumentList $arguments
	):ArgumentValueList {
		$arguments->bindParameters($this->getOptionParameterList());
		$namedParameterIndex = 0;
		/** @var NamedParameter[] */
		$namedParameterList = array_merge(
			$this->getRequiredNamedParameterList(),
			$this->getOptionalNamedParameterList()
		);

		/** @var Parameter[] $parameterList */
		$parameterList = $this->getOptionParameterList();

		$argumentValueList = new ArgumentValueList();

		foreach($arguments as $argument) {
			if($argument instanceof CommandArgument) {
				continue;
			}
			elseif($argument instanceof NamedArgument) {
				/** @var NamedParameter|null $parameter */
				$parameter = $namedParameterList[
					$namedParameterIndex
				] ?? null;

				if(is_null($parameter)) {
					$argumentValueList->set(
						Argument::USER_DATA,
						$argument->getValue()
					);
				}
				else {
					$argumentValueList->set(
						$parameter->getOptionName(),
						$argument->getValue()
					);
				}

				$namedParameterIndex++;
			}
			elseif($argument instanceof Argument) {
				$parameter = $this->getParameterForArgument($argument, $parameterList);

				$argumentValueList->set(
					$parameter->getLongOption(),
					$argument->getValue()
				);
			}
		}

		return $argumentValueList;
	}

	private function checkOptionArguments(ArgumentList $argumentList):void {
		$parameterList = $this->getOptionParameterList();
		foreach($argumentList as $argument) {
			if($argument instanceof LongOptionArgument
			|| $argument instanceof ShortOptionArgument) {
				$this->getParameterForArgument($argument, $parameterList);
			}
		}
	}

	/** @return Parameter[] */
	private function getOptionParameterList():array {
		return array_merge(
			$this->getRequiredParameterList(),
			$this->getOptionalParameterList(),
			[new Parameter(false, "help"), new Parameter(false, "version")]
		);
	}

	/** @param Parameter[] $parameterList */
	private function getParameterForArgument(
		Argument $argument,
		array $parameterList
	):Parameter {
		$isLongOption = $argument instanceof LongOptionArgument;
		foreach($parameterList as $parameter) {
			$option = $isLongOption
				? $parameter->getLongOption()
				: $parameter->getShortOption();
			if($argument->getKey() === $option) {
				return $parameter;
			}
		}

		$prefix = $isLongOption ? "--" : "-";
		throw new InvalidArgumentException($prefix . $argument->getKey());
	}

	protected function write(
		string $message,
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->write($message, $streamName);
	}

	protected function output(
		string $message,
		?Palette $foreground = null,
		?Palette $background = null,
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->writeLine(
			$message,
			$streamName,
			$foreground,
			$background
		);
	}

	protected function setOutputPalette(
		?Palette $foreground = null,
		?Palette $background = null
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->setOutputPalette($foreground, $background);
	}

	protected function resetOutputPalette():void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->resetOutputPalette();
	}

	protected function setOutputFormat(TextFormat...$formats):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->setOutputFormat(...$formats);
	}

	protected function resetOutputFormat():void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->resetOutputFormat();
	}

	protected function createProgressBar(
		int $max = 100,
		string $label = "Progress",
		int $width = 40,
		StreamName $streamName = StreamName::OUT
	):ProgressBar {
		if(!isset($this->stream)) {
			$this->stream = new Stream();
		}

		return new ProgressBar(
			$this->stream,
			$max,
			$label,
			$width,
			$streamName
		);
	}

	protected function saveCursorPosition(
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->savePosition($streamName);
	}

	protected function restoreCursorPosition(
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->restorePosition($streamName);
	}

	protected function moveCursorUp(
		int $amount = 1,
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->moveUp($amount, $streamName);
	}

	protected function moveCursorDown(
		int $amount = 1,
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->moveDown($amount, $streamName);
	}

	protected function moveCursorForward(
		int $amount = 1,
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->moveForward($amount, $streamName);
	}

	protected function moveCursorBack(
		int $amount = 1,
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->moveBack($amount, $streamName);
	}

	protected function setCursorColumn(
		int $column = 1,
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->setColumn($column, $streamName);
	}

	protected function rewindCursor(
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->rewind($streamName);
	}

	protected function clearLine(StreamName $streamName = StreamName::OUT):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->cursor->clearLine($streamName);
	}

	protected function writeLine(
		string $message = "",
		StreamName $streamName = StreamName::OUT
	):void {
		if(!isset($this->stream)) {
			return;
		}

		$this->stream->writeLine($message, $streamName);
	}

	protected function readLine(?string $default = null):string {
		$prefix = "";

		if(!is_null($default)) {
			$prefix = "[$default]";
		}

		$this->write("$prefix > ");
		$line = "";
		if($this->stream) {
			$line = $this->stream->readLine();
		}
		return trim($line) ?: $default ?? "";
	}

	/** @param array<string, string> $documentation */
	private function appendUsageRequiredNamedParameterList(
		string &$message,
		array &$documentation,
	):void {
		foreach($this->getRequiredNamedParameterList() as $parameter) {
			$message .= " ";
			$message .= $parameter->getOptionName();

			$paramDocumentation = $parameter->getDocumentation();
			if(!empty($paramDocumentation)) {
				$documentation[$parameter->getOptionName()] =
					$paramDocumentation;
			}
		}
	}

	/** @param array<string, string> $documentation */
	private function appendUsageOptionalNamedParameterList(
		string &$message,
		array &$documentation,
	):void {
		foreach($this->getOptionalNamedParameterList() as $parameter) {
			$message .= " [";
			$message .= $parameter->getOptionName();
			$message .= "]";

			$paramDocumentation = $parameter->getDocumentation();
			if(!empty($paramDocumentation)) {
				$documentation[$parameter->getOptionName()] =
					"(Optional) " . $paramDocumentation;
			}
		}
	}

	/** @param array<string, string> $documentation */
	private function appendUsageRequiredParameterList(
		string &$message,
		array &$documentation,
	):void {
		foreach($this->getRequiredParameterList() as $parameter) {
			$message .= " --";
			$message .= $parameter->getLongOption();

			if($short = $parameter->getShortOption()) {
				$message .= "|-$short";
			}

			if($parameter->takesValue()) {
				$message .= " ";
				$message .= $parameter->getExampleValue();
			}

			$paramDocumentation = $parameter->getDocumentation();
			if(!empty($paramDocumentation)) {
				$paramDocumentationKey = "--" . $parameter->getLongOption();
				if($short) {
					$paramDocumentationKey .= "|-" . $short;
				}
				$documentation[$paramDocumentationKey] =
					$paramDocumentation;
			}
		}
	}

	/** @param array<string, string> $documentation */
	private function appendUsageOptionalParameterList(
		string &$message,
		array &$documentation,
	):void {
		foreach($this->getOptionalParameterList() as $parameter) {
			$message .= " [--";
			$message .= $parameter->getLongOption();

			if($short = $parameter->getShortOption()) {
				$message .= "|-$short";
			}

			if($parameter->takesValue()) {
				$message .= " ";
				$message .= $parameter->getExampleValue();
			}

			$message .= "]";

			$paramDocumentation = $parameter->getDocumentation();
			if(!empty($paramDocumentation)) {
				$paramDocumentationKey = "--" . $parameter->getLongOption();
				if($short) {
					$paramDocumentationKey .= "|-" . $short;
				}
				$documentation[$paramDocumentationKey] =
					"(Optional) " . $paramDocumentation;
			}
		}
	}

	/** @param array<string, string> $documentation */
	private function appendDocumentation(
		string &$message,
		array &$documentation,
	):void {
		$message .= PHP_EOL;
		$message .= PHP_EOL;

		foreach($documentation as $key => $docString) {
			$wrappedDocs = wordwrap($docString, 55);
			$wrappedDocs = explode("\n", $wrappedDocs);
			foreach($wrappedDocs as $i => $line) {
				if($i === 0) {
					continue;
				}

				$wrappedDocs[$i] = "\t\t\t" . $line;
			}
			$wrappedDocs = implode("\n", $wrappedDocs);

			if(!strstr($key, "-")) {
				$message .= str_repeat(" ", 6);
				$message .= $key;
				$message .= "\t\t";
				$message .= $wrappedDocs;
				$message .= PHP_EOL;
			}
			else {
				$keyParts = explode("|", $key);
				$message .= str_repeat(" ", 2);
				if(isset($keyParts[1])) {
					$message .= $keyParts[1];
					$message .= ", ";
				}

				$message .= $keyParts[0];
				if(!isset($keyParts[1])) {
					$message .= str_repeat(" ", 3);
				}

				$message .= "\t\t";
				$message .= $wrappedDocs;

				$message .= PHP_EOL;
			}
		}
	}
}
