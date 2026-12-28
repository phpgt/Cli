<?php
namespace GT\Cli;

enum TextFormat:int {
	case BOLD = 1;
	case DIM = 2;
	case ITALIC = 3;
	case UNDERLINE = 4;
	case REVERSE = 7;
	case STRIKETHROUGH = 9;
}
