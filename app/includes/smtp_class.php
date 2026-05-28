<?php

class SimpleSMTP {
    private $host;
    private $port;
    private $username;
    private $password;
    private $secure;
    private $timeout = 30;
    private $socket;
    private $debug = true; // Enabled for debugging
    public $error;
    private $log_file = __DIR__ . '/../smtp_debug.log';

    public function __construct($host, $port, $username, $password, $secure = 'tls') {
        $this->host = $host;
        $this->port = $port;
        $this->username = $username;
        $this->password = $password;
        $this->secure = $secure;
        $this->log("Initializing SMTP: $host:$port ($secure)");
    }

    private function log($message) {
        if ($this->debug) {
            $timestamp = date('Y-m-d H:i:s');
            @file_put_contents($this->log_file, "[$timestamp] $message" . PHP_EOL, FILE_APPEND);
        }
    }

    public function send($to, $subject, $body, $fromEmail, $fromName) {
        try {
            $this->log("Connecting...");
            $this->connect();
            $this->log("Connected. Authenticating...");
            $this->auth();
            $this->log("Authenticated. Sending data...");
            
            $this->sendCommand("MAIL FROM: <" . $this->username . ">");
            $this->sendCommand("RCPT TO: <" . $to . ">");
            $this->sendCommand("DATA");
            
            $headers = "MIME-Version: 1.0\r\n";
            $headers .= "Content-type: text/html; charset=UTF-8\r\n";
            $headers .= "From: " . $fromName . " <" . $fromEmail . ">\r\n";
            $headers .= "To: " . $to . "\r\n";
            $headers .= "Subject: " . $subject . "\r\n";
            $headers .= "Date: " . date("r") . "\r\n";
            
            $this->sendData($headers . "\r\n" . $body . "\r\n.");
            
            $this->sendCommand("QUIT");
            $this->disconnect();
            
            $this->log("Email sent successfully to $to");
            return true;
        } catch (Exception $e) {
            $this->error = $e->getMessage();
            $this->log("Error: " . $this->error);
            if ($this->socket) {
                $this->disconnect();
            }
            return false;
        }
    }

    private function connect() {
        $protocol = '';
        if ($this->secure == 'ssl') {
            $protocol = 'ssl://';
        }
        
        $this->socket = fsockopen($protocol . $this->host, $this->port, $errno, $errstr, $this->timeout);
        
        if (!$this->socket) {
            throw new Exception("Could not connect to SMTP host: $errstr ($errno)");
        }
        
        $this->log("Socket opened. Reading greeting...");
        $this->getResponse();
        
        $serverName = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
        $this->sendCommand("EHLO " . $serverName);
        
        if ($this->secure == 'tls') {
            $this->sendCommand("STARTTLS");
            if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception("TLS negotiation failed");
            }
            $this->sendCommand("EHLO " . $serverName);
        }
    }

    private function auth() {
        $this->sendCommand("AUTH LOGIN");
        $this->sendCommand(base64_encode($this->username));
        $this->sendCommand(base64_encode($this->password));
    }

    private function sendCommand($command) {
        // Mask password in logs
        $logCommand = $command;
        if (strpos($command, base64_encode($this->password)) !== false) {
            $logCommand = "AUTH PASSWORD (masked)";
        }
        $this->log("Client: $logCommand");
        
        fputs($this->socket, $command . "\r\n");
        $response = $this->getResponse();
        
        // Códigos de erro SMTP geralmente começam com 4 ou 5
        if (substr($response, 0, 1) == '4' || substr($response, 0, 1) == '5') {
            throw new Exception("SMTP Command failed: $logCommand. Response: $response");
        }
        
        return $response;
    }

    private function sendData($data) {
        $this->log("Client: Sending body data...");
        fputs($this->socket, $data . "\r\n");
        $response = $this->getResponse();
        
        if (substr($response, 0, 1) == '4' || substr($response, 0, 1) == '5') {
            throw new Exception("SMTP Data failed. Response: $response");
        }
        
        return $response;
    }

    private function getResponse() {
        $response = "";
        while ($str = fgets($this->socket, 515)) {
            $response .= $str;
            if (substr($str, 3, 1) == " ") {
                break;
            }
        }
        $this->log("Server: " . trim($response));
        return $response;
    }

    private function disconnect() {
        if ($this->socket) {
            fclose($this->socket);
            $this->socket = null;
            $this->log("Disconnected.");
        }
    }
}
?>
