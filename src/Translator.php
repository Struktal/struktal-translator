<?php

namespace struktal\Translator;

class Translator {
    private static string $translationsDirectory = "";
    private static string $domain = "messages";
    private static string $locale = "en_US";
    /** @var resource|null $translationFile */
    private static $translationFile = null;
    private static int $translationFileSize = 0;
    private static bool $isJSONC = false;

    public static function setTranslationsDirectory(string $path): void {
        self::$translationsDirectory = rtrim($path, "/");
    }

    public static function setDomain(string $domain): void {
        self::$domain = $domain;
        self::openTranslationFile();
    }

    public static function setLocale(string $locale): void {
        self::$locale = $locale;
        self::openTranslationFile();
    }

    private static function openTranslationFile(): void {
        if(self::$translationFile && is_resource(self::$translationFile)) {
            fclose(self::$translationFile);
        }

        $translationFilePathBase = self::$translationsDirectory . "/" . self::$locale . "/" . self::$domain;
        $translationFilePathCandidates = [
            $translationFilePathBase . ".json",
            $translationFilePathBase . ".jsonc"
        ];

        foreach($translationFilePathCandidates as $translationFilePathCandidate) {
            if(!is_file($translationFilePathCandidate)) {
                continue;
            }

            try {
                self::$translationFile = fopen($translationFilePathCandidate, "r");
                if(self::$translationFile === false) {
                    throw new \RuntimeException("Unable to open file: " . $translationFilePathCandidate);
                }

                self::$translationFileSize = filesize($translationFilePathCandidate);
                self::$isJSONC = str_ends_with($translationFilePathCandidate, "jsonc");

                return;
            } catch(\Exception $e) {
                self::$translationFile = null;
                throw new \RuntimeException("Unable to open file: " . $translationFilePathCandidate, 0, $e);
            }
        }

        throw new \RuntimeException("Unable to open file: " . $translationFilePathBase . ".(json,jsonc)");
    }

    public function translate(string $message, array $variables = []): string {
        if(!apcu_exists(self::$locale . "-" . self::$domain)) {
            // Read translations from file
            if(self::$translationFile && is_resource(self::$translationFile)) {
                $translations = fread(self::$translationFile, self::$translationFileSize);
                if(self::$isJSONC) {
                    $translations = (new \struktal\JSONCParser\JSONCParser())->parse($translations);
                }
                $translations = json_decode($translations, true);

                // Store translations in cache
                apcu_store(self::$locale . "-" . self::$domain, $translations);

                if(isset($translations[$message])) {
                    $message = $translations[$message];
                } else {
                    trigger_error("Translation not found: \"{$message}\"", E_USER_WARNING);
                }

                fseek(self::$translationFile, 0);
            }
        } else {
            // Read translations from cache
            $translations = apcu_fetch(self::$locale . "-" . self::$domain);
            if(isset($translations[$message])) {
                $message = $translations[$message];
            } else {
                trigger_error("Translation not found: \"{$message}\"", E_USER_WARNING);
            }
        }

        // Replace the variables in the message
        $messageParts = explode("$$", $message);
        if(count($messageParts) > 1) {
            $message = $messageParts[0];
            for($i = 1; $i < count($messageParts); $i++) {
                $messagePart = $messageParts[$i];
                if($i % 2 === 0) {
                    $message .= $messagePart;
                    continue;
                }

                if(array_key_exists($messagePart, $variables)) {
                    $message .= $variables[$messagePart];
                } else {
                    $message .= "$$" . $messagePart;
                    if($i < count($messageParts) - 1) {
                        $message .= "$$";
                    }
                }
            }
        }

        return $message;
    }

    public function getLocaleForHtmlLang(): string {
        return str_replace("_", "-", self::$locale);
    }

    public static function getAvailableLocales(): array {
        $directories = scandir(self::$translationsDirectory);
        return array_filter($directories, function($directory) {
            return is_dir(self::$translationsDirectory . "/" . $directory) && $directory !== "." && $directory !== "..";
        });
    }
}
