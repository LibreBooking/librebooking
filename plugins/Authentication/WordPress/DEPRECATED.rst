WordPress authentication plugin: deprecated
===========================================

The WordPress authentication plugin is deprecated and will be removed in a
future release. The supported ways to sign in are the LDAP, ActiveDirectory,
SAML and Shibboleth plugins and the OAuth2 login.

What the plugin does
--------------------

It checks user names and passwords through a local WordPress installation.

What to use instead
-------------------

Let WordPress act as an OAuth2/OpenID Connect or SAML identity provider
(with a WordPress plugin for that) and connect it with the OAuth2 login or
the SAML plugin.

See the authentication chapters of the documentation:
https://librebooking.readthedocs.io/

While the plugin is still shipped, LibreBooking writes an error to the log
on each request that loads it.

If you depend on this plugin and none of the alternatives works for you,
please open an issue at https://github.com/LibreBooking/librebooking/issues
and describe your setup.
