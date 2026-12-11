Mellon authentication plugin: deprecated
========================================

The Mellon authentication plugin is deprecated and will be removed in a
future release. The supported ways to sign in are the LDAP, ActiveDirectory,
SAML and Shibboleth plugins and the OAuth2 login.

What the plugin does
--------------------

It reads the attributes that Apache's mod_auth_mellon passes on after a SAML
login.

What to use instead
-------------------

Use the SAML plugin or the Shibboleth plugin, which talk to the SAML
identity provider directly.

See the authentication chapters of the documentation:
https://librebooking.readthedocs.io/

While the plugin is still shipped, LibreBooking writes an error to the log
on each request that loads it.

If you depend on this plugin and none of the alternatives works for you,
please open an issue at https://github.com/LibreBooking/librebooking/issues
and describe your setup.
