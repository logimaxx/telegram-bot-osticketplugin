<?php

require_once INCLUDE_DIR . 'class.plugin.php';

class TelegramTestField extends FormField {
    static $widget = 'TelegramTestWidget';

    function hasData() {
        return false;
    }
}

class TelegramTestWidget extends Widget {
    function render($options=array()) {
        $result = $this->field->get('test_result');
        if (is_array($result) && isset($result['message']) && $result['message'] !== '') {
            $class = !empty($result['ok']) ? 'success-banner' : 'error-banner';
            echo '<div class="' . $class . '">' . Format::htmlchars($result['message']) . '</div>';
        }

        if (!$this->field->get('can_test')) {
            echo '<span class="faded">Save the instance first, then send a test message.</span>';
            return;
        }

        // type=button so Enter still activates Save. The click turns into a
        // named submit, which the instance dialog includes in the POST.
        echo '<input type="button" value="Send test message" onclick="'
            . 'var b=document.createElement(\'input\');'
            . 'b.type=\'submit\';b.name=\'telegram-test\';b.value=\'1\';'
            . 'b.style.display=\'none\';this.form.appendChild(b);b.click();">';
    }
}

class TelegramChoiceField extends ChoiceField {
    function getChoices($verbose=false, $options=array()) {
        if ($this->_choices === null || $verbose) {
            $choices = $this->get('choices');
            if (is_callable($choices)) {
                try {
                    $choices = call_user_func($choices);
                } catch (Throwable $e) {
                    $choices = array();
                }
            }
            $this->_choices = is_array($choices) ? $choices : array();
        }
        return $this->_choices;
    }
}

class TelegramPluginConfig extends PluginConfig {
    function getOptions() {
        return array(
            'telegram' => new SectionBreakField(array(
                'label' => 'Telegram Bot Notification',
                'hint' => 'Create a bot with @BotFather, then paste the token and the destination chat here.',
            )),
            'telegram-bot-token' => new TextboxField(array(
                'label' => 'Bot Token',
                'required' => true,
                'hint' => 'Token from @BotFather, for example 123456789:AAExampleToken',
                'configuration' => array('size'=>80, 'length'=>200),
            )),
            'telegram-chat-id' => new TextboxField(array(
                'label' => 'Chat ID',
                'required' => true,
                // osTicket otherwise rejects values starting with - or @.
                'validator' => 'regex',
                'hint' => 'User, group, or channel id (for example -1001234567890), or a public @channelname',
                'configuration' => array(
                    'size'=>40,
                    'length'=>64,
                    'regex' => '/^(-?\d+|@[A-Za-z][A-Za-z0-9_]{4,31})$/',
                    'validator-error' => 'Enter a numeric chat id (group ids start with -) or a public @channelname',
                ),
            )),
            'telegram-test' => new TelegramTestField(array(
                'label' => 'Send test message',
                'can_test' => $this->canTestConfiguration(),
                'hint' => $this->canTestConfiguration()
                    ? 'Posts a short message using the token and chat id above, including changes that are not saved yet. Ticket filters are not checked.'
                    : 'Save the instance first, then send a test message.',
            )),
            'filters' => new SectionBreakField(array(
                'label' => 'Which tickets are sent',
                'hint' => 'Leave a list empty to ignore that filter. Every new ticket is sent until you select at least one help topic or department.',
            )),
            'telegram-topic-mode' => new ChoiceField(array(
                'label' => 'Help topic filter',
                'choices' => array(
                    'include' => 'Only these help topics',
                    'exclude' => 'All help topics except these',
                ),
                'default' => 'include',
                'configuration' => array('multiselect' => false),
            )),
            'telegram-topic-ids' => new TelegramChoiceField(array(
                'label' => 'Help topics',
                'choices' => function () {
                    return $this->helpTopicChoices();
                },
                'configuration' => array('multiselect' => true),
                'hint' => 'Applies only when at least one help topic is selected.',
            )),
            'telegram-dept-mode' => new ChoiceField(array(
                'label' => 'Department filter',
                'choices' => array(
                    'include' => 'Only these departments',
                    'exclude' => 'All departments except these',
                ),
                'default' => 'include',
                'configuration' => array('multiselect' => false),
            )),
            'telegram-dept-ids' => new TelegramChoiceField(array(
                'label' => 'Departments',
                'choices' => function () {
                    return $this->departmentChoices();
                },
                'configuration' => array('multiselect' => true),
                'hint' => 'Applies only when at least one department is selected.',
            )),
            'message' => new SectionBreakField(array(
                'label' => 'What is included in the message',
            )),
            'telegram-include-link' => new BooleanField(array(
                'label' => 'Include ticket link',
                'default' => true,
            )),
            'telegram-include-name' => new BooleanField(array(
                'label' => 'Include requester name',
                'default' => true,
            )),
            'telegram-include-email' => new BooleanField(array(
                'label' => 'Include requester email',
                'default' => true,
            )),
            'telegram-include-subject' => new BooleanField(array(
                'label' => 'Include subject',
                'default' => true,
            )),
            'telegram-include-topic' => new BooleanField(array(
                'label' => 'Include help topic',
                'default' => true,
            )),
            'telegram-include-body' => new BooleanField(array(
                'label' => 'Include ticket message',
                'default' => false,
            )),
            'telegram-include-form' => new BooleanField(array(
                'label' => 'Include form fields',
                'default' => true,
            )),
            'telegram-form-fields' => new TextareaField(array(
                'label' => 'Form fields',
                'hint' => 'Field labels to include, one per line. Leave empty to send every filled-in form field. Matching ignores case.',
                'configuration' => array('rows'=>6, 'cols'=>60, 'html'=>false),
            )),
            'debug' => new BooleanField(array(
                'label' => 'Debug message in error.log',
                'default' => false,
            )),
        );
    }

    function helpTopicChoices() {
        try {
            if (class_exists('Topic') && method_exists('Topic', 'getHelpTopics')) {
                $topics = Topic::getHelpTopics(false, true);
                if (is_array($topics)) {
                    return $topics;
                }
            }
        } catch (Throwable $e) {
        }
        return array();
    }

    function departmentChoices() {
        try {
            if (class_exists('Dept') && method_exists('Dept', 'getDepartments')) {
                $depts = Dept::getDepartments(array('manager' => null));
                if (is_array($depts)) {
                    return $depts;
                }
            }
        } catch (Throwable $e) {
        }
        return array();
    }

    function pre_save(&$config, &$errors) {
        if (!$this->isConfigurationTest() || !$this->canTestConfiguration()) {
            return true;
        }

        $token = isset($config['telegram-bot-token']) ? $config['telegram-bot-token'] : '';
        $chatId = isset($config['telegram-chat-id']) ? $config['telegram-chat-id'] : '';
        $result = $this->runConfigurationTest($token, $chatId);
        $form = method_exists($this, 'getForm') ? $this->getForm() : null;
        $field = (is_object($form) && method_exists($form, 'getField')) ? $form->getField('telegram-test') : null;
        if (is_object($field) && method_exists($field, 'set')) {
            $field->set('test_result', $result);
        } elseif (is_array($result) && !empty($result['message'])) {
            $errors['telegram-test'] = $result['message'];
        }

        // Keep the dialog open and leave the saved configuration unchanged.
        return false;
    }

    function canTestConfiguration() {
        return method_exists($this, 'getInstance') && (bool) $this->getInstance();
    }

    function isConfigurationTest() {
        return isset($_POST['telegram-test']) && (string) $_POST['telegram-test'] !== '';
    }

    function runConfigurationTest($token, $chatId) {
        $failed = array('ok' => false, 'message' => 'The configuration test could not be started.');
        if (!method_exists($this, 'getInstance')) {
            return $failed;
        }
        $instance = $this->getInstance();
        if (!is_object($instance) || !method_exists($instance, 'getPlugin')) {
            return $failed;
        }
        try {
            $plugin = $instance->getPlugin();
        } catch (Throwable $e) {
            return $failed;
        }
        if (!is_object($plugin) || !method_exists($plugin, 'probeConfiguration')) {
            return $failed;
        }
        try {
            $result = $plugin->probeConfiguration($token, $chatId);
        } catch (Throwable $e) {
            return $failed;
        }
        if (!is_array($result) || !isset($result['message'])) {
            return $failed;
        }
        return $result;
    }
}
